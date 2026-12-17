<?php

declare(strict_types=1);

/** @return array{0: int, 1: string, 2: string} exit code, output, errors */
function cli(string $db, array $args, string $stdin = '', array $env = []): array
{
    $command = array_merge([PHP_BINARY, dirname(__DIR__) . '/bin/promptbook'], $args);
    $env += ['PROMPTBOOK_DB' => $db, 'PATH' => getenv('PATH') ?: '/usr/bin:/bin'];
    $process = proc_open($command, [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, null, $env);
    fwrite($pipes[0], $stdin);
    fclose($pipes[0]);
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    return [proc_close($process), $out, $err];
}

function test_command_line(): void
{
    $dir = sys_get_temp_dir() . '/promptbook-test-' . bin2hex(random_bytes(4));
    $db = "$dir/library.sqlite";

    [$code, $out] = cli($db, ['list']);
    same(0, $code);
    contains("code-review\tv1\tlanguage,diff\tCode review", $out, 'a new library starts with example prompts');
    same(1, substr_count(cli($db, ['list', 'customer'])[1], "\n"));

    [$code, $out] = cli($db, ['get', 'code-review', '--var', 'language=Rust', '--var-file', 'diff=-'], "+ fn main() {}\n");
    same(0, $code);
    contains("Review this Rust change", $out);
    contains("<change>\n+ fn main() {}\n\n</change>", $out);

    [$code, , $err] = cli($db, ['get', 'code-review', '--var=language=Go']);
    same(1, $code);
    contains('missing diff', $err);
    [$code, $out] = cli($db, ['get', 'code-review', '--allow-missing', '--var', 'nope=1']);
    same(0, $code);
    contains('{{ diff }}', $out);

    same(2, cli($db, ['get'])[0]);
    same(2, cli($db, ['get', 'nope'])[0]);
    same(2, cli($db, ['get', 'code-review', '--var', 'novalue'])[0]);
    same(2, cli($db, ['get', 'code-review', '--bogus'])[0]);
    same(2, cli($db, ['dance'])[0]);
    contains('Usage: promptbook', cli($db, ['help'])[1]);

    [$code] = cli($db, ['export', "$dir/out.json"]);
    same(0, $code);
    $data = json_decode((string) file_get_contents("$dir/out.json"), true);
    same(3, count($data['prompts']));
    $data['prompts'][0]['versions'][] = ['body' => 'A new text'];
    file_put_contents("$dir/in.json", json_encode($data));
    same([0, "imported: 0 new, 1 updated, 2 unchanged\n"], array_slice(cli($db, ['import', "$dir/in.json"]), 0, 2));
    same(2, cli($db, ['import', "$dir/missing.json"])[0]);

    same([0, ''], array_slice(cli("$dir/empty.sqlite", ['list'], '', ['PROMPTBOOK_EXAMPLES' => '0']), 0, 2), 'examples can be turned off');
    foreach (glob("$dir/*") as $file) {
        unlink($file);
    }
    rmdir($dir);
}
