<?php

declare(strict_types=1);

use Promptbook\Database;
use Promptbook\Library;
use Promptbook\ValidationError;

function library(): Library
{
    return new Library(Database::open(':memory:'));
}

function test_create_and_find(): void
{
    $lib = library();
    check($lib->isEmpty());
    $p = $lib->create("  Code   review ", "Review {{ diff }}\r\n\n", 'Finds bugs', 'Code, review, code, Bad Tag!');
    same('code-review', $p['slug']);
    same('Code review', $p['title']);
    same("Review {{ diff }}", $p['body'], 'trailing space is removed and line endings normalized');
    same(['code', 'review', 'bad-tag'], $p['tags']);
    same(['diff'], $p['variables']);
    same([1, 1, 'First version'], [$p['version'], $p['latest'], $p['note']]);
    same('code-review-2', $lib->create('Code review!', 'x')['slug'], 'slugs stay unique');
    same('prompt', $lib->create('!!!', 'x')['slug']);
    same('cafe-creme', $lib->create('Café crème', 'x')['slug']);
    same(null, $lib->find('missing'));
}

function test_validation(): void
{
    $lib = library();
    throws(ValidationError::class, fn () => $lib->create('', 'x'), 'title');
    throws(ValidationError::class, fn () => $lib->create('T', "  \n "), 'no text');
    throws(ValidationError::class, fn () => $lib->create(str_repeat('t', 201), 'x'), '200');
    throws(ValidationError::class, fn () => $lib->create('T', str_repeat('x', Library::MAX_BODY + 1)), '100,000');
    throws(ValidationError::class, fn () => $lib->create('T', 'x', '', implode(',', range(1, 21))), '20 tags');
    throws(ValidationError::class, fn () => $lib->create('T', 'x', '', str_repeat('a', 41)), '40');
    throws(ValidationError::class, fn () => $lib->create('T', "bad \xff byte"), 'UTF-8');
    check($lib->isEmpty(), 'nothing was saved');
}

function test_versions_restore_and_delete(): void
{
    $lib = library();
    $lib->create('Greet', 'Hello {{ name }}');
    $r = $lib->update('greet', 'Greeting', 'Hello {{ name }}', 'now with a description', ['x']);
    check(!$r['new_version'], 'same text, no new version');
    same(['Greeting', 'now with a description', ['x'], 1], [$r['prompt']['title'], $r['prompt']['description'], $r['prompt']['tags'], $r['prompt']['version']]);
    $r = $lib->update('greet', 'Greeting', 'Hi {{ name }}!', '', [], 'shorter');
    check($r['new_version']);
    same([2, 'shorter', 'greet'], [$r['prompt']['version'], $r['prompt']['note'], $r['prompt']['slug']], 'the slug stays when the title changes');
    same('Hello {{ name }}', $lib->find('greet', 1)['body']);
    same(2, $lib->find('greet', 1)['latest']);
    same(null, $lib->find('greet', 9));
    same([2, 1], array_column($lib->versions('greet'), 'number'));
    $r = $lib->restore('greet', 1);
    same([3, 'Hello {{ name }}', 'Restored version 1'], [$r['prompt']['version'], $r['prompt']['body'], $r['prompt']['note']]);
    check(!$lib->restore('greet', 3)['new_version'], 'restoring the current text changes nothing');
    throws(ValidationError::class, fn () => $lib->restore('greet', 7), 'no version 7');
    throws(ValidationError::class, fn () => $lib->update('nope', 'T', 'x'), 'does not exist');
    check($lib->delete('greet'));
    check(!$lib->delete('greet'));
    same([], $lib->versions('greet'), 'versions go with the prompt');
}

function test_search_and_tags(): void
{
    $lib = library();
    $lib->create('Summary', 'Summarize {{ text }}', 'for managers', 'writing');
    $lib->create('Code review', 'Find bugs in {{ diff }}', '', 'code, review');
    $lib->create('100% sure_thing', 'Plain text', '', 'writing, code');
    same(3, count($lib->search()));
    same(['summary'], array_column($lib->search('MANAGERS'), 'slug'), 'searches descriptions, any case');
    same(['code-review'], array_column($lib->search('bugs diff'), 'slug'), 'every word must match');
    same(['100-sure-thing'], array_column($lib->search('100%'), 'slug'), '% is searched literally');
    same(['100-sure-thing'], array_column($lib->search('e_t'), 'slug'), '_ is searched literally');
    same(['100-sure-thing', 'summary'], array_column($lib->search('', 'writing'), 'slug'));
    same([], $lib->search('', 'writ'), 'tags match whole');
    same(['code' => 2, 'review' => 1, 'writing' => 2], $lib->tags());
}

function test_export_and_import(): void
{
    $lib = library();
    $lib->create('One', 'first');
    $lib->update('one', 'One', 'second', '', 'a');
    $lib->create('Two', 'two {{ x }}', 'desc', 'b');
    $export = $lib->export();
    same('promptbook/1', $export['format']);
    same(['first', 'second'], array_column($export['prompts'][0]['versions'], 'body'));

    $copy = library();
    same(['created' => 2, 'updated' => 0, 'unchanged' => 0], $copy->import(json_decode(json_encode($export), true)));
    same([2, 'second', ['a']], [$copy->find('one')['version'], $copy->find('one')['body'], $copy->find('one')['tags']]);
    same(['created' => 0, 'updated' => 0, 'unchanged' => 2], $copy->import($export), 'importing twice changes nothing');

    $export['prompts'][1]['versions'][] = ['body' => 'two {{ x }} changed'];
    same(['created' => 0, 'updated' => 1, 'unchanged' => 1], $copy->import($export));
    same([2, 'Imported'], [$copy->find('two')['version'], $copy->find('two')['note']]);

    throws(ValidationError::class, fn () => $copy->import(['prompts' => []]), 'not a promptbook export');
    $bad = ['format' => 'promptbook/1', 'prompts' => [['title' => 'New', 'versions' => [['body' => 'ok']]], ['title' => 'Bad', 'versions' => [['body' => 5]]]]];
    throws(ValidationError::class, fn () => $copy->import($bad), 'without text');
    same(null, $copy->find('new'), 'a failed import saves nothing');
}
