<?php

declare(strict_types=1);

namespace Promptbook;

/** A few useful prompts for a new library, so there is something to try straight away. */
final class Examples
{
    public static function add(Library $library): void
    {
        $library->create(
            'Summary for a busy reader',
            <<<'P'
            Summarize the text below for {{ audience }}.

            Start with the one thing they most need to know, in one sentence. Then give up to five short points on what was decided, what is still open and what they need to do. Leave out background they already know. If the text does not say something, do not guess it.

            <text>
            {{ text }}
            </text>
            P,
            'Turns long documents, threads or meeting notes into a short summary.',
            'writing, summary',
        );
        $library->create(
            'Code review',
            <<<'P'
            Review this {{ language }} change as a careful senior engineer.

            Look for bugs first: wrong results, unhandled errors, security problems, race conditions and missing tests. Then mention anything that will be hard to maintain. For each problem, quote the line, say what goes wrong and when, and suggest a fix. Say plainly if you find nothing serious.

            <change>
            {{ diff }}
            </change>
            P,
            'Finds bugs and risks in a diff before it is merged.',
            'code, review',
        );
        $library->create(
            'Reply to a customer',
            <<<'P'
            Write a reply to the customer message below, from {{ company }} support.

            Be warm and direct. Answer their question first, using only the facts in the notes. If the notes do not cover something, say we will check and get back to them, and do not promise anything the notes do not promise. End with one clear next step. Keep it under 150 words.

            <notes>
            {{ notes }}
            </notes>

            <message>
            {{ message }}
            </message>
            P,
            'A support reply that stays within what you actually know.',
            'support, writing',
        );
    }
}
