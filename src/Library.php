<?php

declare(strict_types=1);

namespace Promptbook;

use PDO;

final class ValidationError extends \InvalidArgumentException
{
}

/** The prompts and every saved version of each. */
final class Library
{
    public const MAX_BODY = 100_000;

    public function __construct(private PDO $db)
    {
    }

    public function isEmpty(): bool
    {
        return (int) $this->db->query('SELECT COUNT(*) FROM prompts')->fetchColumn() === 0;
    }

    /**
     * @param string|list<string> $tags
     * @return array<string, mixed> the new prompt
     */
    public function create(string $title, string $body, string $description = '', string|array $tags = [], string $note = ''): array
    {
        [$title, $body, $description, $tags] = $this->clean($title, $body, $description, $tags);
        $now = self::now();
        $this->db->beginTransaction();
        try {
            $slug = $this->freeSlug(self::slugify($title));
            $this->db->prepare('INSERT INTO prompts (slug, title, description, tags, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$slug, $title, $description, self::tagField($tags), $now, $now]);
            $this->addVersion((int) $this->db->lastInsertId(), 1, $body, $note === '' ? 'First version' : $note, $now);
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        return $this->find($slug);
    }

    /**
     * Save changes. A changed text becomes a new version; title, description and tags are updated in place.
     *
     * @param string|list<string> $tags
     * @return array{prompt: array<string, mixed>, new_version: bool}
     */
    public function update(string $slug, string $title, string $body, string $description = '', string|array $tags = [], string $note = ''): array
    {
        $prompt = $this->find($slug) ?? throw new ValidationError('That prompt does not exist.');
        [$title, $body, $description, $tags] = $this->clean($title, $body, $description, $tags);
        $now = self::now();
        $changed = $body !== $prompt['body'];
        $this->db->beginTransaction();
        try {
            $this->db->prepare('UPDATE prompts SET title = ?, description = ?, tags = ?, updated_at = ? WHERE id = ?')
                ->execute([$title, $description, self::tagField($tags), $now, $prompt['id']]);
            if ($changed) {
                $this->addVersion($prompt['id'], $prompt['version'] + 1, $body, $note, $now);
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        return ['prompt' => $this->find($slug), 'new_version' => $changed];
    }

    /** @return array<string, mixed>|null the prompt with its latest version, or a given version */
    public function find(string $slug, ?int $version = null): ?array
    {
        $sql = 'SELECT p.*, v.number AS version, v.body, v.note, v.created_at AS version_created_at,
                       (SELECT MAX(number) FROM versions WHERE prompt_id = p.id) AS latest
                FROM prompts p JOIN versions v ON v.prompt_id = p.id
                WHERE p.slug = ? AND v.number = ' . ($version === null ? '(SELECT MAX(number) FROM versions WHERE prompt_id = p.id)' : '?');
        $statement = $this->db->prepare($sql);
        $statement->execute($version === null ? [$slug] : [$slug, $version]);
        $row = $statement->fetch();
        return $row ? self::shape($row) : null;
    }

    /** @return list<array<string, mixed>> newest first */
    public function versions(string $slug): array
    {
        $statement = $this->db->prepare('SELECT v.number, v.note, v.created_at, LENGTH(v.body) AS length
            FROM versions v JOIN prompts p ON p.id = v.prompt_id WHERE p.slug = ? ORDER BY v.number DESC');
        $statement->execute([$slug]);
        return array_map(static fn ($r) => ['number' => (int) $r['number'], 'length' => (int) $r['length']] + $r, $statement->fetchAll());
    }

    /** @return array{prompt: array<string, mixed>, new_version: bool} */
    public function restore(string $slug, int $number): array
    {
        $current = $this->find($slug) ?? throw new ValidationError('That prompt does not exist.');
        $old = $this->find($slug, $number) ?? throw new ValidationError("There is no version $number.");
        return $this->update($slug, $current['title'], $old['body'], $current['description'], $current['tags'], "Restored version $number");
    }

    public function delete(string $slug): bool
    {
        $statement = $this->db->prepare('DELETE FROM prompts WHERE slug = ?');
        $statement->execute([$slug]);
        return $statement->rowCount() > 0;
    }

    /** @return list<array<string, mixed>> matching prompts, most recently changed first */
    public function search(string $query = '', string $tag = ''): array
    {
        $sql = 'SELECT p.*, v.number AS version, v.body, v.note, v.created_at AS version_created_at, v.number AS latest
                FROM prompts p JOIN versions v ON v.prompt_id = p.id
                WHERE v.number = (SELECT MAX(number) FROM versions WHERE prompt_id = p.id)';
        $params = [];
        foreach (preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . addcslashes(mb_strtolower($word), '%_\\') . '%';
            $sql .= " AND (LOWER(p.title) LIKE ? ESCAPE '\\' OR LOWER(p.description) LIKE ? ESCAPE '\\'
                      OR LOWER(p.tags) LIKE ? ESCAPE '\\' OR LOWER(v.body) LIKE ? ESCAPE '\\')";
            array_push($params, $like, $like, $like, $like);
        }
        if ($tag !== '') {
            $sql .= ' AND p.tags LIKE ?';
            $params[] = '%,' . addcslashes($tag, '%_') . ',%';
        }
        $statement = $this->db->prepare($sql . ' ORDER BY p.updated_at DESC, p.id DESC');
        $statement->execute($params);
        return array_map(self::shape(...), $statement->fetchAll());
    }

    /** @return array<string, int> tag => number of prompts, by name */
    public function tags(): array
    {
        $counts = [];
        foreach ($this->db->query('SELECT tags FROM prompts')->fetchAll(PDO::FETCH_COLUMN) as $field) {
            foreach (array_filter(explode(',', $field)) as $tag) {
                $counts[$tag] = ($counts[$tag] ?? 0) + 1;
            }
        }
        ksort($counts);
        return $counts;
    }

    /** @return array{format: string, exported_at: string, prompts: list<array<string, mixed>>} */
    public function export(): array
    {
        $prompts = [];
        foreach ($this->db->query('SELECT * FROM prompts ORDER BY id')->fetchAll() as $p) {
            $versions = $this->db->prepare('SELECT number, body, note, created_at FROM versions WHERE prompt_id = ? ORDER BY number');
            $versions->execute([$p['id']]);
            $prompts[] = [
                'slug' => $p['slug'],
                'title' => $p['title'],
                'description' => $p['description'],
                'tags' => self::tagList($p['tags']),
                'created_at' => $p['created_at'],
                'versions' => array_map(static fn ($v) => ['number' => (int) $v['number']] + $v, $versions->fetchAll()),
            ];
        }
        return ['format' => 'promptbook/1', 'exported_at' => self::now(), 'prompts' => $prompts];
    }

    /**
     * Add prompts from an export. A prompt whose slug exists gets the imported latest text as a new version if it differs.
     *
     * @param array<string, mixed> $data
     * @return array{created: int, updated: int, unchanged: int}
     */
    public function import(array $data): array
    {
        if (($data['format'] ?? null) !== 'promptbook/1' || !is_array($data['prompts'] ?? null)) {
            throw new ValidationError('This is not a promptbook export.');
        }
        $counts = ['created' => 0, 'updated' => 0, 'unchanged' => 0];
        $this->db->beginTransaction();
        try {
            foreach ($data['prompts'] as $index => $item) {
                $versions = is_array($item['versions'] ?? null) ? array_values($item['versions']) : [];
                if (!is_array($item) || !is_string($item['title'] ?? null) || $versions === []) {
                    throw new ValidationError('Prompt ' . ($index + 1) . ' in the file has no title or no versions.');
                }
                foreach ($versions as $v) {
                    if (!is_array($v) || !is_string($v['body'] ?? null)) {
                        throw new ValidationError("\"{$item['title']}\" has a version without text.");
                    }
                }
                $slug = is_string($item['slug'] ?? null) ? self::slugify($item['slug']) : '';
                $existing = $slug !== '' ? $this->find($slug) : null;
                $latest = end($versions);
                if ($existing) {
                    if ($existing['body'] === $latest['body']) {
                        $counts['unchanged']++;
                        continue;
                    }
                    $this->addVersion($existing['id'], $existing['version'] + 1, $this->clean($existing['title'], $latest['body'])[1], 'Imported', self::now());
                    $this->db->prepare('UPDATE prompts SET updated_at = ? WHERE id = ?')->execute([self::now(), $existing['id']]);
                    $counts['updated']++;
                    continue;
                }
                [$title, , $description, $tags] = $this->clean($item['title'], $latest['body'], (string) ($item['description'] ?? ''), $item['tags'] ?? []);
                $created = is_string($item['created_at'] ?? null) ? $item['created_at'] : self::now();
                $slug = $this->freeSlug($slug !== '' ? $slug : self::slugify($title));
                $this->db->prepare('INSERT INTO prompts (slug, title, description, tags, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$slug, $title, $description, self::tagField($tags), $created, self::now()]);
                $id = (int) $this->db->lastInsertId();
                foreach ($versions as $n => $v) {
                    $body = $this->clean($title, $v['body'])[1];
                    $this->addVersion($id, $n + 1, $body, (string) ($v['note'] ?? ''), is_string($v['created_at'] ?? null) ? $v['created_at'] : $created);
                }
                $counts['created']++;
            }
            $this->db->commit();
        } catch (\Throwable $error) {
            $this->db->rollBack();
            throw $error;
        }
        return $counts;
    }

    public static function slugify(string $text): string
    {
        $ascii = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text) : $text;
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
        return substr($slug, 0, 60) ?: 'prompt';
    }

    /** @return list<string> */
    public static function parseTags(string|array $tags): array
    {
        $list = is_array($tags) ? $tags : explode(',', $tags);
        $clean = [];
        foreach ($list as $tag) {
            if (!is_string($tag)) {
                throw new ValidationError('Tags must be text.');
            }
            $tag = trim((string) preg_replace('/[^a-z0-9-]+/', '-', strtolower(trim($tag))), '-');
            if ($tag !== '') {
                $clean[$tag] = true;
            }
        }
        $clean = array_keys($clean);
        if (count($clean) > 20) {
            throw new ValidationError('Use at most 20 tags.');
        }
        foreach ($clean as $tag) {
            if (strlen($tag) > 40) {
                throw new ValidationError('Tags can be at most 40 characters.');
            }
        }
        return $clean;
    }

    /** @return array{0: string, 1: string, 2: string, 3: list<string>} */
    private function clean(string $title, string $body, string $description = '', string|array $tags = []): array
    {
        $title = trim(preg_replace('/\s+/u', ' ', $title) ?? '');
        $body = rtrim(str_replace("\r\n", "\n", $body));
        $description = trim($description);
        if ($title === '') {
            throw new ValidationError('Give the prompt a title.');
        }
        if (mb_strlen($title) > 200) {
            throw new ValidationError('The title can be at most 200 characters.');
        }
        if (trim($body) === '') {
            throw new ValidationError('The prompt has no text.');
        }
        if (mb_strlen($body) > self::MAX_BODY) {
            throw new ValidationError('The prompt is longer than 100,000 characters.');
        }
        if (mb_strlen($description) > 1000) {
            throw new ValidationError('The description can be at most 1,000 characters.');
        }
        if (!mb_check_encoding($title . $body . $description, 'UTF-8')) {
            throw new ValidationError('The text is not valid UTF-8.');
        }
        return [$title, $body, $description, self::parseTags($tags)];
    }

    private function addVersion(int $promptId, int $number, string $body, string $note, string $at): void
    {
        $this->db->prepare('INSERT INTO versions (prompt_id, number, body, note, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$promptId, $number, $body, mb_substr(trim($note), 0, 200), $at]);
    }

    private function freeSlug(string $slug): string
    {
        $statement = $this->db->prepare('SELECT 1 FROM prompts WHERE slug = ?');
        $candidate = $slug;
        for ($n = 2; ; $n++) {
            $statement->execute([$candidate]);
            if ($statement->fetchColumn() === false) {
                return $candidate;
            }
            $candidate = "$slug-$n";
        }
    }

    /** @param list<string> $tags */
    private static function tagField(array $tags): string
    {
        return ',' . implode(',', $tags) . ($tags ? ',' : '');
    }

    /** @return list<string> */
    private static function tagList(string $field): array
    {
        return array_values(array_filter(explode(',', $field)));
    }

    /** @param array<string, mixed> $row */
    private static function shape(array $row): array
    {
        $row['id'] = (int) $row['id'];
        $row['version'] = (int) $row['version'];
        $row['latest'] = (int) $row['latest'];
        $row['tags'] = self::tagList($row['tags']);
        $row['variables'] = Template::variables($row['body']);
        return $row;
    }

    private static function now(): string
    {
        return gmdate('Y-m-d H:i:s');
    }
}
