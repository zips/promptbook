<?php

declare(strict_types=1);

use Promptbook\App;
use Promptbook\Request;
use Promptbook\Response;

/** A browser stand-in: one session, requests handled in-process. */
final class Browser
{
    public array $session = [];
    public App $app;

    public function __construct(public Promptbook\Library $library, string $password = '')
    {
        $this->app = new App($library, $password);
    }

    public function get(string $path, array $query = [], array $headers = []): Response
    {
        return $this->app->handle(new Request('GET', $path, $query, [], [], $headers), $this->session);
    }

    public function post(string $path, array $form = [], bool $withToken = true, array $files = []): Response
    {
        if ($withToken) {
            $this->get('/login');
            $form += ['csrf' => $this->session['csrf']];
        }
        return $this->app->handle(new Request('POST', $path, [], $form, $files), $this->session);
    }

    public function api(string $method, string $path, string $body = '', array $headers = [], array $query = []): array
    {
        $response = $this->app->handle(new Request($method, $path, $query, [], [], $headers, $body), $this->session);
        same('application/json; charset=utf-8', $response->headers['Content-Type']);
        return [$response->status, json_decode($response->body, true)];
    }
}

function browser(string $password = ''): Browser
{
    $library = library();
    $library->create('Code review', "Review this {{ language }} change.\n\n{{ diff }}", 'Finds bugs', 'code');
    return new Browser($library, $password);
}

function test_pages_list_show_and_fill(): void
{
    $b = browser();
    $list = $b->get('/');
    same(200, $list->status);
    contains('<strong>Code review</strong>', $list->body);
    contains('language, diff · version 1', $list->body);
    contains('href="/?tag=code"', $list->body);
    contains('1 found', $b->get('/', ['q' => 'bugs'])->body);
    contains('No prompts match.', $b->get('/', ['q' => 'nothing'])->body);

    $show = $b->get('/p/code-review', ['v' => ['language' => 'Go']]);
    contains('<pre id="preview">Review this Go change.', $show->body, 'filled in on the server without JavaScript');
    contains('1 left to fill in', $show->body);
    contains('data-var="diff"', $show->body);
    same(404, $b->get('/p/nope')->status);
    same(404, $b->get('/p/code-review/v/5')->status);
    same(404, $b->get('/elsewhere')->status);
}

function test_everything_is_escaped(): void
{
    $b = browser();
    $b->post('/new', ['title' => '<img src=x onerror=alert(1)>', 'body' => '</script><script>alert(2)</script> {{ x }}', 'tags' => '']);
    $page = $b->get('/p/img-src-x-onerror-alert-1', ['v' => ['x' => '"><b>']])->body;
    check(!str_contains($page, '<img src=x'), 'title is escaped');
    check(!str_contains($page, '<script>alert(2)'), 'body is escaped');
    check(!str_contains($page, '"><b>'), 'filled values are escaped');
    contains('\u003C\/script\u003E', $page, 'the template JSON cannot close its script element');
}

function test_create_edit_versions_and_diff(): void
{
    $b = browser();
    $r = $b->post('/new', ['title' => 'Translate', 'body' => 'Translate {{ text }}', 'tags' => 'lang, writing', 'description' => 'Any language']);
    same([303, '/p/translate'], [$r->status, $r->headers['Location']]);
    contains('Saved.', $b->get('/p/translate')->body);
    check(!str_contains($b->get('/p/translate')->body, 'Saved.'), 'the message shows once');

    $form = ['title' => 'Translate', 'body' => 'Translate {{ text }} into {{ language }}', 'tags' => 'lang', 'note' => 'pick the language'];
    same('/p/translate', $b->post('/p/translate/edit', $form)->headers['Location']);
    contains('Saved as version 2.', $b->get('/p/translate')->body);
    $b->post('/p/translate/edit', $form);
    contains('The text did not change', $b->get('/p/translate')->body);

    $history = $b->get('/p/translate/history')->body;
    contains('2 versions', $history);
    contains('/p/translate/diff?from=1&amp;to=2', $history);
    $diff = $b->get('/p/translate/diff', ['from' => '1', 'to' => '2'])->body;
    contains('<span class="del">- Translate {{ text }}' . "\n</span>", $diff);
    contains('<span class="add">+ Translate {{ text }} into {{ language }}' . "\n</span>", $diff);
    contains('1 line added, 1 removed', $diff);
    same(404, $b->get('/p/translate/diff', ['from' => '0', 'to' => '2'])->status);

    $old = $b->get('/p/translate/v/1')->body;
    contains('This is an older version.', $old);
    $b->post('/p/translate/restore/1');
    contains('Version 1 restored as version 3.', $b->get('/p/translate')->body);

    $edit = $b->get('/p/translate/edit')->body;
    contains('value="lang"', $edit);
    $bad = $b->post('/p/translate/edit', ['title' => '', 'body' => 'kept text']);
    same(422, $bad->status);
    contains('Give the prompt a title.', $bad->body);
    contains('kept text</textarea>', $bad->body, 'what was typed is kept');

    same('/', $b->post('/p/translate/delete')->headers['Location']);
    same(404, $b->get('/p/translate')->status);
}

function test_forms_need_the_session_token(): void
{
    $b = browser();
    same(403, $b->post('/new', ['title' => 'X', 'body' => 'y', 'csrf' => 'forged'], false)->status);
    same(403, $b->post('/p/code-review/delete', [], false)->status);
    check($b->library->find('code-review') !== null);
    same(404, $b->get('/p/code-review/delete')->status, 'deleting needs POST');
}

function test_export_and_import_pages(): void
{
    $b = browser();
    $export = $b->get('/export');
    contains('attachment; filename="promptbook-', $export->headers['Content-Disposition']);
    $file = tempnam(sys_get_temp_dir(), 'pb');
    file_put_contents($file, $export->body);
    $other = new Browser(library());
    $r = $other->post('/import', [], true, ['file' => ['tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)]]);
    same(303, $r->status);
    contains('Imported: 1 new, 0 updated, 0 unchanged.', $other->get('/')->body);
    file_put_contents($file, 'not json');
    same(422, $other->post('/import', [], true, ['file' => ['tmp_name' => $file, 'error' => UPLOAD_ERR_OK, 'size' => 8]])->status);
    same(422, $other->post('/import')->status);
    unlink($file);
}

function test_password(): void
{
    $b = browser('s3cret');
    same('/login', $b->get('/')->headers['Location']);
    same('/login', $b->get('/p/code-review')->headers['Location']);
    same(401, $b->post('/login', ['password' => 'wrong'])->status);
    $token = $b->session['csrf'];
    same(303, $b->post('/login', ['password' => 's3cret'])->status);
    check($b->session['csrf'] !== $token, 'a new form token after signing in');
    same(200, $b->get('/')->status);
    contains('Sign out', $b->get('/')->body);
    $b->post('/logout');
    same('/login', $b->get('/')->headers['Location']);

    [$status] = $b->api('GET', '/api/prompts');
    same(401, $status);
    [$status, $data] = $b->api('GET', '/api/prompts', '', ['authorization' => 'Bearer s3cret']);
    same([200, 1], [$status, count($data['prompts'])]);
    same('/', browser()->post('/login')->headers['Location'], 'no password, nothing to sign in to');
}

function test_api(): void
{
    $b = browser();
    $b->library->update('code-review', 'Code review', 'Review {{ language }}: {{ diff }}', 'Finds bugs', 'code');
    [$status, $data] = $b->api('GET', '/api/prompts');
    same(200, $status);
    same(['slug' => 'code-review', 'title' => 'Code review', 'description' => 'Finds bugs', 'tags' => ['code'], 'version' => 2,
        'latest_version' => 2, 'variables' => ['language', 'diff']], array_diff_key($data['prompts'][0], ['updated_at' => 1]));

    [, $one] = $b->api('GET', '/api/prompts/code-review', '', [], ['version' => '1']);
    same([1, "Review this {{ language }} change.\n\n{{ diff }}"], [$one['version'], $one['body']]);

    [$status, $r] = $b->api('POST', '/api/prompts/code-review/render', '{"variables": {"language": "Go", "diff": "x", "extra": "y"}}');
    same([200, 'Review Go: x', []], [$status, $r['text'], $r['missing']]);
    [, $r] = $b->api('POST', '/api/prompts/code-review/render', '{"variables": {"language": "Go"}, "version": 1}');
    same([1, ['diff']], [$r['version'], $r['missing']]);

    same(400, $b->api('POST', '/api/prompts/code-review/render', 'nope')[0]);
    same(400, $b->api('POST', '/api/prompts/code-review/render', '{"variables": 3}')[0]);
    same(405, $b->api('GET', '/api/prompts/code-review/render')[0]);
    same(405, $b->api('DELETE', '/api/prompts/code-review')[0]);
    same(404, $b->api('GET', '/api/prompts/nope')[0]);
    same(404, $b->api('GET', '/api/other')[0]);
}
