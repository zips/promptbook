<?php

declare(strict_types=1);

namespace Promptbook;

/** Routes requests to pages and the JSON API. Session data is passed in so it can be tested without a server. */
final class App
{
    private const MAX_IMPORT = 20_000_000;

    /** @var array<string, mixed> */
    private array $session = [];

    public function __construct(
        private Library $library,
        private string $password = '',
        private string $templates = __DIR__ . '/../templates',
    ) {
    }

    /** @param array<string, mixed> $session */
    public function handle(Request $request, array &$session): Response
    {
        $this->session = &$session;
        $this->session['csrf'] ??= bin2hex(random_bytes(16));
        try {
            return $this->route($request);
        } catch (ValidationError $error) {
            return str_starts_with($request->path, '/api/')
                ? Response::json(['error' => $error->getMessage()], 422)
                : $this->page('error', ['title' => 'Could not save', 'message' => $error->getMessage()], 422);
        }
    }

    private function route(Request $request): Response
    {
        $path = rtrim($request->path, '/') ?: '/';
        $method = $request->method;

        if (str_starts_with($path, '/api/')) {
            return $this->api($request, $path);
        }
        if ($path === '/login') {
            return $method === 'POST' ? $this->login($request) : $this->page('login', ['title' => 'Sign in', 'error' => '']);
        }
        if ($this->password !== '' && empty($this->session['signed_in'])) {
            return Response::redirect('/login');
        }
        if ($method === 'POST' && !hash_equals((string) $this->session['csrf'], $request->string('csrf'))) {
            return $this->page('error', ['title' => 'Expired form', 'message' => 'The form expired. Go back, reload the page and try again.'], 403);
        }

        if ($path === '/logout' && $method === 'POST') {
            $this->session = ['csrf' => bin2hex(random_bytes(16))];
            return Response::redirect('/login');
        }
        if ($path === '/') {
            $q = $request->string('q');
            $tag = $request->string('tag');
            return $this->page('list', [
                'title' => 'Prompts',
                'q' => $q,
                'tag' => $tag,
                'prompts' => $this->library->search($q, $tag),
                'tags' => $this->library->tags(),
            ]);
        }
        if ($path === '/new') {
            if ($method === 'POST') {
                return $this->save($request, null);
            }
            return $this->page('form', ['title' => 'New prompt', 'prompt' => null, 'values' => ['title' => '', 'description' => '', 'tags' => '', 'body' => '', 'note' => ''], 'error' => '']);
        }
        if ($path === '/export') {
            $name = 'promptbook-' . gmdate('Y-m-d') . '.json';
            return new Response(200, json_encode($this->library->export(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
                ['Content-Type' => 'application/json; charset=utf-8', 'Content-Disposition' => "attachment; filename=\"$name\""]);
        }
        if ($path === '/import' && $method === 'POST') {
            return $this->import($request);
        }
        if (preg_match('#^/p/([a-z0-9-]+)(?:/(edit|history|diff|delete|v/(\d+)|restore/(\d+)))?$#', $path, $m)) {
            $slug = $m[1];
            $action = $m[2] ?? '';
            $prompt = $this->library->find($slug);
            if ($prompt === null) {
                return $this->notFound();
            }
            return match (true) {
                $action === '' => $this->show($request, $prompt, $prompt),
                $action === 'edit' && $method === 'POST' => $this->save($request, $prompt),
                $action === 'edit' => $this->page('form', ['title' => 'Edit ' . $prompt['title'], 'prompt' => $prompt, 'error' => '',
                    'values' => ['title' => $prompt['title'], 'description' => $prompt['description'], 'tags' => implode(', ', $prompt['tags']), 'body' => $prompt['body'], 'note' => '']]),
                $action === 'history' => $this->page('history', ['title' => 'History of ' . $prompt['title'], 'prompt' => $prompt, 'versions' => $this->library->versions($slug)]),
                $action === 'diff' => $this->diff($request, $prompt),
                $action === 'delete' && $method === 'POST' => $this->delete($prompt),
                isset($m[3]) && $m[3] !== '' => $this->showVersion($request, $prompt, (int) $m[3]),
                isset($m[4]) && $m[4] !== '' && $method === 'POST' => $this->restore($prompt, (int) $m[4]),
                default => $this->notFound(),
            };
        }
        return $this->notFound();
    }

    private function login(Request $request): Response
    {
        if ($this->password === '') {
            return Response::redirect('/');
        }
        if (!hash_equals((string) $this->session['csrf'], $request->string('csrf'))) {
            return $this->page('login', ['title' => 'Sign in', 'error' => 'The form expired. Try again.'], 403);
        }
        if (!hash_equals($this->password, $request->string('password'))) {
            usleep(300_000);
            return $this->page('login', ['title' => 'Sign in', 'error' => 'That password is not right.'], 401);
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $this->session['signed_in'] = true;
        $this->session['csrf'] = bin2hex(random_bytes(16));
        return Response::redirect('/');
    }

    /** @param array<string, mixed>|null $prompt */
    private function save(Request $request, ?array $prompt): Response
    {
        $values = [];
        foreach (['title', 'description', 'tags', 'body', 'note'] as $field) {
            $values[$field] = $request->string($field);
        }
        try {
            if ($prompt === null) {
                $saved = $this->library->create($values['title'], $values['body'], $values['description'], $values['tags'], $values['note']);
                $this->flash('Saved.');
            } else {
                $result = $this->library->update($prompt['slug'], $values['title'], $values['body'], $values['description'], $values['tags'], $values['note']);
                $saved = $result['prompt'];
                $this->flash($result['new_version'] ? "Saved as version {$saved['version']}." : 'Saved. The text did not change, so there is no new version.');
            }
        } catch (ValidationError $error) {
            return $this->page('form', ['title' => $prompt ? 'Edit ' . $prompt['title'] : 'New prompt', 'prompt' => $prompt,
                'values' => $values, 'error' => $error->getMessage()], 422);
        }
        return Response::redirect('/p/' . $saved['slug']);
    }

    /**
     * @param array<string, mixed> $prompt the prompt, for its title and links
     * @param array<string, mixed> $version the text to show
     */
    private function show(Request $request, array $prompt, array $version): Response
    {
        $values = is_array($request->query['v'] ?? null) ? array_filter($request->query['v'], 'is_string') : [];
        return $this->page('show', [
            'title' => $prompt['title'],
            'prompt' => $prompt,
            'version' => $version,
            'values' => $values,
            'rendered' => Template::render($version['body'], $values),
        ]);
    }

    /** @param array<string, mixed> $prompt */
    private function showVersion(Request $request, array $prompt, int $number): Response
    {
        $version = $this->library->find($prompt['slug'], $number);
        return $version ? $this->show($request, $prompt, $version) : $this->notFound();
    }

    /** @param array<string, mixed> $prompt */
    private function diff(Request $request, array $prompt): Response
    {
        $to = (int) ($request->query['to'] ?? $prompt['version']);
        $from = (int) ($request->query['from'] ?? $to - 1);
        $old = $this->library->find($prompt['slug'], $from);
        $new = $this->library->find($prompt['slug'], $to);
        if (!$old || !$new) {
            return $this->notFound();
        }
        return $this->page('diff', ['title' => "{$prompt['title']}: version $from to $to", 'prompt' => $prompt,
            'from' => $old, 'to' => $new, 'lines' => Diff::lines($old['body'], $new['body'])]);
    }

    /** @param array<string, mixed> $prompt */
    private function restore(array $prompt, int $number): Response
    {
        $result = $this->library->restore($prompt['slug'], $number);
        $this->flash($result['new_version'] ? "Version $number restored as version {$result['prompt']['version']}." : "Version $number is already the current text.");
        return Response::redirect('/p/' . $prompt['slug']);
    }

    /** @param array<string, mixed> $prompt */
    private function delete(array $prompt): Response
    {
        $this->library->delete($prompt['slug']);
        $this->flash("Deleted \"{$prompt['title']}\" and its history.");
        return Response::redirect('/');
    }

    private function import(Request $request): Response
    {
        $file = $request->files['file'] ?? null;
        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($file['tmp_name'] ?? null)) {
            throw new ValidationError('Choose a promptbook export file to import.');
        }
        if (($file['size'] ?? 0) > self::MAX_IMPORT) {
            throw new ValidationError('The file is larger than 20 MB.');
        }
        $data = json_decode((string) file_get_contents($file['tmp_name']), true);
        if (!is_array($data)) {
            throw new ValidationError('The file is not JSON.');
        }
        $counts = $this->library->import($data);
        $this->flash("Imported: {$counts['created']} new, {$counts['updated']} updated, {$counts['unchanged']} unchanged.");
        return Response::redirect('/');
    }

    private function api(Request $request, string $path): Response
    {
        if ($this->password !== '' && empty($this->session['signed_in'])) {
            $token = preg_match('/^Bearer\s+(.+)$/i', $request->headers['authorization'] ?? '', $m) ? trim($m[1]) : '';
            if (!hash_equals($this->password, $token)) {
                return Response::json(['error' => 'send the password as a Bearer token'], 401);
            }
        }
        if ($path === '/api/prompts' && $request->method === 'GET') {
            $items = array_map(fn ($p) => $this->publicPrompt($p, false), $this->library->search($request->string('q'), $request->string('tag')));
            return Response::json(['prompts' => $items]);
        }
        if (!preg_match('#^/api/prompts/([a-z0-9-]+)(/render)?$#', $path, $m)) {
            return Response::json(['error' => 'not found'], 404);
        }
        $version = isset($request->query['version']) ? (int) $request->query['version'] : null;
        $values = [];
        if (($m[2] ?? '') === '/render') {
            if ($request->method !== 'POST') {
                return Response::json(['error' => 'use POST with {"variables": {...}}'], 405);
            }
            $input = json_decode($request->body, true);
            if (!is_array($input) || (isset($input['variables']) && !is_array($input['variables']))) {
                return Response::json(['error' => 'send JSON like {"variables": {"name": "value"}}'], 400);
            }
            $values = $input['variables'] ?? [];
            $version = isset($input['version']) ? (int) $input['version'] : $version;
        } elseif ($request->method !== 'GET') {
            return Response::json(['error' => 'method not allowed'], 405);
        }
        $prompt = $this->library->find($m[1], $version);
        if ($prompt === null) {
            return Response::json(['error' => 'no such prompt or version'], 404);
        }
        if (($m[2] ?? '') === '/render') {
            $rendered = Template::render($prompt['body'], $values);
            return Response::json(['slug' => $prompt['slug'], 'version' => $prompt['version'], 'text' => $rendered['text'], 'missing' => $rendered['missing']]);
        }
        return Response::json($this->publicPrompt($prompt, true));
    }

    /** @param array<string, mixed> $p */
    private function publicPrompt(array $p, bool $withBody): array
    {
        $out = ['slug' => $p['slug'], 'title' => $p['title'], 'description' => $p['description'], 'tags' => $p['tags'],
            'version' => $p['version'], 'latest_version' => $p['latest'], 'variables' => $p['variables'], 'updated_at' => $p['updated_at']];
        return $withBody ? $out + ['body' => $p['body']] : $out;
    }

    private function flash(string $message): void
    {
        $this->session['flash'] = $message;
    }

    private function notFound(): Response
    {
        return $this->page('error', ['title' => 'Not found', 'message' => 'There is no page here.'], 404);
    }

    /** @param array<string, mixed> $data */
    private function page(string $name, array $data, int $status = 200): Response
    {
        $data += [
            'csrf' => $this->session['csrf'],
            'flash' => $this->session['flash'] ?? '',
            'signedIn' => $this->password !== '' && !empty($this->session['signed_in']),
            'q' => '',
        ];
        unset($this->session['flash']);
        $content = $this->render($name, $data);
        return new Response($status, $this->render('layout', $data + ['content' => $content]));
    }

    /** @param array<string, mixed> $data */
    private function render(string $name, array $data): string
    {
        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require "{$this->templates}/$name.php";
        } finally {
            $output = (string) ob_get_clean();
        }
        return $output;
    }
}
