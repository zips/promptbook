<?php

declare(strict_types=1);

use Promptbook\Diff;
use Promptbook\Template;

function test_variables_are_found_in_order_once(): void
{
    same(['name', 'topic', 'x_2'], Template::variables("Hi {{name}}, about {{ topic }}. {{name}} {{  x_2  }} {{ 9bad }} {{ two words }} {name}"));
    same([], Template::variables('No variables here.'));
}

function test_render_fills_in_one_pass(): void
{
    same(['text' => 'Hi Ana, Ana.', 'missing' => []], Template::render('Hi {{ name }}, {{name}}.', ['name' => 'Ana']));
    same(['text' => 'Hi {{ name }} about 3', 'missing' => ['name']], Template::render('Hi {{ name }} about {{ n }}', ['n' => 3, 'name' => '']));
    same('value with {{ other }} inside', Template::render('{{ a }}', ['a' => 'value with {{ other }} inside', 'other' => 'X'])['text'],
        'a value is not filled in again');
    same(['{{ a }}', ['a']], array_values(Template::render('{{ a }}', ['a' => ['not', 'text']])));
}

function test_diff(): void
{
    same([[' ', 'a'], ['-', 'b'], ['+', 'B'], [' ', 'c']], Diff::lines("a\nb\nc", "a\nB\nc"));
    same([['+', 'x']], Diff::lines('', 'x'));
    same([['-', 'x']], Diff::lines('x', ''));
    same([], Diff::lines('', ''));
    same([[' ', 'a'], ['+', 'new'], [' ', 'b']], Diff::lines("a\r\nb", "a\nnew\nb"), 'Windows line endings compare equal');
    $old = implode("\n", range(1, 50));
    $new = str_replace("\n25\n", "\n25\nextra\n", $old);
    $ops = Diff::lines($old, $new);
    same(51, count($ops));
    same(['+', 'extra'], $ops[25]);
}
