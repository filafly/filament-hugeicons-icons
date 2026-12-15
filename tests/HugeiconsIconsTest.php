<?php

namespace Filafly\Icons\Hugeicons\Tests;

use BladeUI\Icons\Factory;
use Filafly\Icons\Hugeicons\Enums\Hugeicons;
use Filafly\Icons\Hugeicons\HugeiconsIcons;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Enums\IconSize;
use Filament\Support\Facades\FilamentIcon;
use Filament\Support\Icons\IconManager;
use Filament\Tables\View\TablesIconAlias;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionEnumBackedCase;

class HugeiconsIconsTest extends TestCase
{
    /**
     * Every alias Filament defines in its *IconAlias classes, read from the installed version.
     *
     * @return array<string, string> constant => alias
     */
    public static function filamentAliases(): array
    {
        $aliases = [];

        foreach (glob(dirname(__DIR__).'/vendor/filament/*/src/View/*IconAlias.php') as $file) {
            preg_match('/^namespace\s+([^;]+);/m', file_get_contents($file), $matches);
            $class = $matches[1].'\\'.basename($file, '.php');

            foreach ((new ReflectionClass($class))->getConstants() as $name => $alias) {
                $aliases[class_basename($class).'::'.$name] = $alias;
            }
        }

        return $aliases;
    }

    /**
     * Filament's own alias normalization, or the alias unchanged on 4.0 and 4.1,
     * which have no normalizeAlias() and no renamed keys.
     */
    private static function normalize(string $alias): string
    {
        return method_exists(IconManager::class, 'normalizeAlias')
            ? IconManager::normalizeAlias($alias)
            : $alias;
    }

    /** @return array<string, string> */
    private function iconMap(): array
    {
        $property = (new ReflectionClass(HugeiconsIcons::class))->getProperty('iconMap');

        return $property->getValue(new HugeiconsIcons);
    }

    /** Names in free-icons.txt, compared the way generate-icon-cases.php does: no hyphens, any case. */
    private static function freeKeys(): array
    {
        $free = file(dirname(__DIR__).'/free-icons.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        return array_flip(array_map(fn (string $name): string => strtolower(str_replace('-', '', $name)), $free));
    }

    public function test_it_finds_filaments_alias_classes(): void
    {
        // Filament 4.0 defines 141; later releases add more.
        $this->assertGreaterThan(100, count(self::filamentAliases()));
    }

    public function test_every_filament_alias_is_mapped(): void
    {
        $mapped = array_map(self::normalize(...), array_keys($this->iconMap()));

        $missing = array_filter(
            self::filamentAliases(),
            fn (string $alias): bool => ! in_array(self::normalize($alias), $mapped, true),
        );

        $this->assertSame([], $missing, 'Filament aliases with no Hugeicons icon: '.implode(', ', array_keys($missing)));
    }

    public function test_every_mapped_icon_is_a_hugeicons_enum_case(): void
    {
        foreach ($this->iconMap() as $alias => $icon) {
            $this->assertInstanceOf(Hugeicons::class, $icon, "{$alias} is not mapped to a Hugeicons case");
        }
    }

    public function test_every_enum_case_has_an_svg_in_blade_hugeicons(): void
    {
        $factory = app(Factory::class);
        $missing = [];

        foreach (Hugeicons::cases() as $case) {
            try {
                $factory->svg($case->getIconForSize(IconSize::Medium));
            } catch (\Throwable) {
                $missing[] = $case->value;
            }
        }

        $this->assertSame([], $missing, 'Enum cases with no SVG: '.implode(', ', $missing));
    }

    public function test_only_cases_outside_the_free_set_are_deprecated(): void
    {
        $freeKeys = self::freeKeys();
        $wrong = [];

        foreach (Hugeicons::cases() as $case) {
            $free = isset($freeKeys[strtolower(str_replace('-', '', $case->value))]);
            $deprecated = str_contains((string) (new ReflectionEnumBackedCase(Hugeicons::class, $case->name))->getDocComment(), '@deprecated');

            if ($free === $deprecated) {
                $wrong[] = $case->name;
            }
        }

        $this->assertSame([], $wrong, 'Free icons marked @deprecated, or legacy cases not marked: '.implode(', ', $wrong));
    }

    public function test_deprecated_cases_point_at_a_free_case(): void
    {
        $freeKeys = self::freeKeys();

        foreach (Hugeicons::cases() as $case) {
            $doc = (string) (new ReflectionEnumBackedCase(Hugeicons::class, $case->name))->getDocComment();

            if (! preg_match('/Use (\w+), the same icon/', $doc, $matches)) {
                continue;
            }

            $replacement = constant(Hugeicons::class.'::'.$matches[1]);

            $this->assertArrayHasKey(strtolower(str_replace('-', '', $replacement->value)), $freeKeys, "{$case->name} points at {$matches[1]}, which is not free");
        }
    }

    public function test_the_mapped_icons_are_all_in_the_free_set(): void
    {
        $freeKeys = self::freeKeys();

        foreach ($this->iconMap() as $alias => $icon) {
            $this->assertArrayHasKey(strtolower(str_replace('-', '', $icon->value)), $freeKeys, "{$alias} uses {$icon->name}, which is not in the free set");
        }
    }

    public function test_enum_cases_resolve_to_the_hugeicons_blade_prefix(): void
    {
        $this->assertSame('hugeicons-delete-01', Hugeicons::Delete01->getIconForSize(IconSize::Small));
        $this->assertSame('hugeicons-search-01', Hugeicons::Search01->getIconForSize(IconSize::Large));
    }

    public function test_registering_replaces_filaments_icons(): void
    {
        HugeiconsIcons::make()->registerIcons();

        $this->assertSame('hugeicons-search-01', FilamentIcon::resolve('panels::global-search.field'));
        $this->assertSame('hugeicons-delete-01', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('hugeicons-text', FilamentIcon::resolve(TablesIconAlias::FILTERS_QUERY_BUILDER_CONSTRAINTS_TEXT));

        foreach (self::filamentAliases() as $constant => $alias) {
            $this->assertNotNull(FilamentIcon::resolve($alias), "{$constant} resolves to nothing");
            $this->assertStringStartsWith('hugeicons-', FilamentIcon::resolve($alias), "{$constant} is not a Hugeicons icon");
        }
    }

    public function test_the_plugin_registers_icons_when_a_panel_boots(): void
    {
        $panel = Panel::make()->id('admin')->default()->plugin(HugeiconsIcons::make());
        Filament::registerPanel($panel);

        $this->assertSame('filafly-filament-hugeicons-icons', $panel->getPlugin('filafly-filament-hugeicons-icons')->getId());

        $panel->getPlugin('filafly-filament-hugeicons-icons')->boot($panel);

        $this->assertSame('hugeicons-house-05', FilamentIcon::resolve('panels::pages.dashboard.navigation-item'));
    }

    public function test_aliases_and_icons_can_be_overridden(): void
    {
        HugeiconsIcons::make()
            ->overrideAlias('actions::delete-action', Hugeicons::Eraser)
            ->overrideIcons([Hugeicons::Search01->value => Hugeicons::Search02])
            ->registerIcons();

        $this->assertSame('hugeicons-eraser', FilamentIcon::resolve('actions::delete-action'));
        $this->assertSame('hugeicons-delete-01', FilamentIcon::resolve('actions::delete-action.grouped'));
        $this->assertSame('hugeicons-search-02', FilamentIcon::resolve('tables::search-field'));
    }

    #[DataProvider('styleCalls')]
    public function test_hugeicons_has_a_single_style(callable $call): void
    {
        $this->assertSame([], HugeiconsIcons::make()->getAvailableStyleNames());

        $this->expectException(InvalidArgumentException::class);

        $call(HugeiconsIcons::make());
    }

    public static function styleCalls(): array
    {
        return [
            'style()' => [fn (HugeiconsIcons $icons) => $icons->style('solid')],
            'overrideStyleForAlias()' => [fn (HugeiconsIcons $icons) => $icons->overrideStyleForAlias('tables::search-field', 'solid')],
        ];
    }
}
