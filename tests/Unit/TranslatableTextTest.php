<?php

/*
| Fails when a Blade view shows text that is not wrapped in __() (P6).
| Heuristic: Blade comments, echoes, @php/@verbatim blocks, directives, tags and
| <script>/<style>/<pre>/<textarea> bodies are skipped; any remaining run of text
| with two letters in a row is reported. Text mixed with PHP ({, $, ->, &) is
| left to review. Static UI attributes (label, title, placeholder, help,
| description, empty, heading on components; placeholder, title, aria-label,
| alt, wire:confirm on any tag) must be translated too.
*/

function untranslatedIn(string $s): array
{
    $found = [];
    $n = strlen($s);
    $i = 0;
    $text = '';
    $flush = function () use (&$text, &$found) {
        $run = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        $text = '';
        if ($run !== '' && preg_match('/[A-Za-z]{2}/', $run) && ! preg_match('/[{}$<>&]|=>|->/', $run)) {
            $found[] = $run;
        }
    };
    $skipTo = function (string $needle, int $from) use ($s, $n): int {
        $e = strpos($s, $needle, $from);

        return $e === false ? $n : $e + strlen($needle);
    };
    while ($i < $n) {
        foreach (['{{--' => '--}}', '{!!' => '!!}', '{{' => '}}'] as $open => $close) {
            if (substr_compare($s, $open, $i, strlen($open)) === 0) {
                $flush();
                $i = $skipTo($close, $i + strlen($open));

                continue 2;
            }
        }
        if ($s[$i] === '@') {
            if (preg_match('/\G@(php|verbatim)\b(?!\s*\()/', $s, $m, 0, $i)) {
                $flush();
                $i = $skipTo('@end'.$m[1], $i + 1);

                continue;
            }
            if (preg_match('/\G@[A-Za-z_]\w*/', $s, $m, 0, $i) && ($i === 0 || ! preg_match('/[\w.]/', $s[$i - 1]))) {
                $flush();
                $j = $i + strlen($m[0]);
                $k = $j;
                while ($k < $n && ($s[$k] === ' ' || $s[$k] === "\t")) {
                    $k++;
                }
                if ($k < $n && $s[$k] === '(') {
                    $depth = 0;
                    $q = null;
                    for (; $k < $n; $k++) {
                        $c = $s[$k];
                        if ($q !== null) {
                            if ($c === '\\') {
                                $k++;
                            } elseif ($c === $q) {
                                $q = null;
                            }
                        } elseif ($c === '"' || $c === "'") {
                            $q = $c;
                        } elseif ($c === '(') {
                            $depth++;
                        } elseif ($c === ')' && --$depth === 0) {
                            break;
                        }
                    }
                    $i = $k + 1;
                } else {
                    $i = $j;
                }

                continue;
            }
        }
        if ($s[$i] === '<' && preg_match('/\G<\/?[A-Za-z!]/', $s, $m, 0, $i)) {
            $flush();
            $k = $i + 1;
            $q = null;
            while ($k < $n) {
                if ($q === null && substr_compare($s, '{{', $k, 2) === 0) {
                    $k = $skipTo('}}', $k + 2);

                    continue;
                }
                $c = $s[$k];
                if ($q !== null) {
                    if ($c === $q) {
                        $q = null;
                    }
                } elseif ($c === '"' || $c === "'") {
                    $q = $c;
                } elseif ($c === '>') {
                    break;
                }
                $k++;
            }
            $tag = substr($s, $i, $k + 1 - $i);
            $i = $k + 1;
            $attrs = str_starts_with($tag, '<x-') ? 'label|title|description|placeholder|help|empty|heading|aria-label|alt|wire:confirm' : 'placeholder|title|aria-label|alt|wire:confirm';
            if (preg_match_all('/(?<![:\w-])('.$attrs.')="([^"]*)"/', $tag, $mm, PREG_SET_ORDER)) {
                foreach ($mm as $a) {
                    if (preg_match('/[A-Za-z]{2}/', $a[2]) && ! preg_match('/\{\{|\$|&/', $a[2])) {
                        $found[] = $a[1].'="'.$a[2].'"';
                    }
                }
            }
            if (preg_match('/^<(script|style|pre|textarea)\b/i', $tag, $raw) && ! str_ends_with($tag, '/>')) {
                $close = stripos($s, '</'.$raw[1], $i);
                $i = $close === false ? $n : $close;
            }

            continue;
        }
        $text .= $s[$i];
        $i++;
    }
    $flush();

    return $found;
}

it('finds untranslated text with the heuristic', function () {
    expect(untranslatedIn('<p>Hello there</p> {{ __("Fine") }} <x-input label="Name" /> <x-input :label="__(\'Ok\')" /> @if ($a) Shown @endif {{-- Comment --}}'))
        ->toBe(['Hello there', 'label="Name"', 'Shown']);
});

it('has no untranslated visible text in Blade views', function () {
    $files = array_merge(
        glob(base_path('resources/views/{,*/,*/*/,*/*/*/}*.blade.php'), GLOB_BRACE) ?: [],
        glob(base_path('app/Modules/*/resources/views/{,*/,*/*/,*/*/*/}*.blade.php'), GLOB_BRACE) ?: [],
    );
    expect(count($files))->toBeGreaterThan(150);

    $problems = [];
    foreach (array_unique($files) as $file) {
        foreach (untranslatedIn((string) file_get_contents($file)) as $text) {
            $problems[] = str_replace(base_path().'/', '', $file).': '.$text;
        }
    }

    expect($problems)->toBe([]);
});
