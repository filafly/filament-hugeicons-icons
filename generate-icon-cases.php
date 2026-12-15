<?php

/**
 * Regenerates src/Enums/Hugeicons.php from the SVGs shipped by afatmustafa/blade-hugeicons.
 *
 * blade-hugeicons ships more SVGs than Hugeicons' free set, so only icons listed in
 * free-icons.txt (the exports of the MIT-licensed @hugeicons/core-free-icons npm package)
 * become enum cases. Cases already in the enum are always kept, so a regeneration never
 * removes or renames one. Kept cases that are not in the free set any more are marked
 * @deprecated, pointing at the free icon they were renamed to where there is one ($renamed).
 *
 * To update:
 *   composer update afatmustafa/blade-hugeicons
 *   npm pack @hugeicons/core-free-icons && tar -tzf hugeicons-core-free-icons-*.tgz \
 *     | sed -n 's|^package/dist/esm/\(.*\)Icon\.js$|\1|p' | sort > free-icons.txt
 *   php generate-icon-cases.php
 */
$root = __DIR__;
$enumFile = "{$root}/src/Enums/Hugeicons.php";
$svgPath = "{$root}/vendor/afatmustafa/blade-hugeicons/resources/svg";
$freeList = "{$root}/free-icons.txt";

if (! is_dir($svgPath)) {
    fwrite(STDERR, "SVG directory not found: {$svgPath}. Run composer install first.\n");
    exit(1);
}

function caseName(string $name): string
{
    return implode('', array_map('ucfirst', explode('-', $name)));
}

// Names match across the two packages once hyphens and case are ignored: "grid-2-x-2" is Grid2x2.
function matchKey(string $name): string
{
    return strtolower(str_replace('-', '', $name));
}

// Older cases whose icon is in the free set under a newer name (same drawing).
$renamed = [
    'ArrangeByNumbers19' => 'ArrangeByNumbersOneNine',
    'ArrangeByNumbers91' => 'ArrangeByNumbersNineOne',
    'FirstBrecket' => 'FirstBracket',
    'FirstBrecketCircle' => 'FirstBracketCircle',
    'FirstBrecketSquare' => 'FirstBracketSquare',
    'RootFirstBrecket' => 'RootFirstBracket',
    'RootSecondBrecket' => 'RootSecondBracket',
    'RootThirdBrecket' => 'RootThirdBracket',
    'SecondBrecket' => 'SecondBracket',
    'SecondBrecketCircle' => 'SecondBracketCircle',
    'SecondBrecketSquare' => 'SecondBracketSquare',
    'Sorting19' => 'SortingOneNine',
    'Sorting91' => 'SortingNineOne',
    'ThirdBrecket' => 'ThirdBracket',
    'ThirdBrecketCircle' => 'ThirdBracketCircle',
    'ThirdBrecketSquare' => 'ThirdBracketSquare',
    'TropicalStormTracks' => 'TropicalStormTracks01',
];

$svgs = array_map(fn ($file) => basename($file, '.svg'), glob("{$svgPath}/*.svg"));

// Existing cases, kept as they are.
preg_match_all("/^    case (\w+) = '([^']+)';$/m", file_get_contents($enumFile), $matches, PREG_SET_ORDER);
$cases = [];
foreach ($matches as [, $case, $name]) {
    if (! in_array($name, $svgs, true)) {
        fwrite(STDERR, "Existing case {$case} has no SVG ({$name}.svg) in blade-hugeicons\n");
        exit(1);
    }

    $cases[$case] = $name;
}
$kept = count($cases);
$covered = array_flip(array_map('matchKey', $cases));

$svgsByKey = [];
foreach ($svgs as $name) {
    $svgsByKey[matchKey($name)][] = $name;
}

$freeIcons = file($freeList, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
$freeKeys = array_flip(array_map('matchKey', $freeIcons));

$notInBlade = [];
foreach ($freeIcons as $free) {
    $key = matchKey($free);

    if (isset($covered[$key])) {
        continue;
    }

    if (! isset($svgsByKey[$key])) {
        $notInBlade[] = $free;

        continue;
    }

    // Some icons have two spellings in blade-hugeicons (log-in, login): prefer the one whose
    // case name matches the free export name.
    $candidates = $svgsByKey[$key];
    $exact = array_values(array_filter($candidates, fn ($name) => caseName($name) === $free));
    $name = $exact[0] ?? $candidates[0];
    $case = caseName($name);

    if (preg_match('/^[0-9]/', $case)) {
        $case = 'Icon'.$case;
    }

    if (isset($cases[$case])) {
        fwrite(STDERR, "Duplicate case name {$case} for {$name} and {$cases[$case]}\n");
        exit(1);
    }

    $cases[$case] = $name;
    $covered[$key] = true;
}

asort($cases);

foreach ($renamed as $old => $new) {
    if (! isset($cases[$old], $cases[$new])) {
        fwrite(STDERR, "Renamed pair {$old} => {$new} is not in the enum\n");
        exit(1);
    }
}

$lines = implode("\n", array_map(
    function ($case, $name) use ($freeKeys, $renamed) {
        $line = "    case {$case} = '{$name}';";

        if (isset($freeKeys[matchKey($name)])) {
            return $line;
        }

        $note = isset($renamed[$case])
            ? "Not in Hugeicons' free set under this name. Use {$renamed[$case]}, the same icon."
            : "Not in Hugeicons' free set. Kept so existing code keeps working.";

        return "    /** @deprecated {$note} */\n{$line}";
    },
    array_keys($cases),
    $cases,
));

$enum = <<<PHP
<?php

namespace Filafly\Icons\Hugeicons\Enums;

use Filament\Support\Contracts\ScalableIcon;
use Filament\Support\Enums\IconSize;

enum Hugeicons: string implements ScalableIcon
{
{$lines}

    public function getIconForSize(IconSize \$size): string
    {
        return match (\$size) {
            default => "hugeicons-\$this->value",
        };
    }
}

PHP;

file_put_contents($enumFile, $enum);

echo 'Generated '.count($cases).' Hugeicons cases ('.$kept.' kept, '.(count($cases) - $kept)." added)\n";

if ($notInBlade !== []) {
    echo count($notInBlade).' free icons not in blade-hugeicons yet: '.implode(', ', $notInBlade)."\n";
}
