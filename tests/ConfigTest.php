<?php

declare(strict_types=1);

namespace Localization\Tests;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Localization\Locales;
use Localization\LocalizationServiceProvider;
use Orchestra\Testbench\Attributes\DefineEnvironment;
use PHPUnit\Framework\Attributes\DataProvider;

final class ConfigTest extends TestCase
{
    public function test_the_config_publishes_with_the_localization_config_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(LocalizationServiceProvider::class, 'localization-config');

        $this->assertSame([config_path('localization.php')], array_values($paths));
    }

    public function test_the_stub_publishes_dated_with_the_localization_migrations_tag(): void
    {
        $paths = ServiceProvider::pathsToPublish(LocalizationServiceProvider::class, 'localization-migrations');

        $this->assertSame(array_map('realpath', glob(__DIR__ . '/../database/migrations/*.php') ?: []), array_map('realpath', array_keys($paths)));
        $this->assertSame([database_path('migrations/2026_10_19_000000_add_locale_to_users_table.php')], array_values($paths));
    }

    /** @return iterable<string, array{mixed, string}> config, message */
    public static function malformedLocales(): iterable
    {
        yield 'a duplicate code' => [['en', 'fr', 'en'], 'localization.locales: [en] is listed twice.'];
        yield 'a malformed code' => [['en', 'EN_us'], '[EN_us] is not an hreflang code'];
        yield 'a code => name map' => [['fr' => 'Français', 'en' => ''], 'list the codes only'];
        yield 'a code that is not a string' => [['en', 1], "localization.locales: list the codes only, default first, e.g. ['en', 'fr']; label them with your own translations."];
        yield 'codes and names mixed' => [['en', 'fr' => 'Français'], "localization.locales: list the codes only, default first, e.g. ['en', 'fr']; label them with your own translations."];
        yield 'not a list' => ['en,fr', "localization.locales: list the codes only, default first, e.g. ['en', 'fr']; label them with your own translations."];
    }

    #[DataProvider('malformedLocales')]
    public function test_malformed_locales_throw(mixed $locales, string $message): void
    {
        config(['localization.locales' => $locales]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains($message);

        Locales::configured();
    }

    public function test_the_first_of_two_or_more_locales_is_the_default_and_one_false_or_null_is_none(): void
    {
        config(['localization.locales' => ['fr', 'en']]);
        $this->assertEquals(new Locales(['fr', 'en'], 'fr'), Locales::configured());

        config(['localization.locales' => ['en']]);
        $this->assertNull(Locales::configured());

        config(['localization.locales' => false]);
        $this->assertNull(Locales::configured());

        config(['localization.locales' => null]);
        $this->assertNull(Locales::configured());
    }

    public function test_a_list_with_gaps_reads_its_codes_in_order(): void
    {
        config(['localization.locales' => array_filter(['fr', '', 'en'])]);

        $this->assertEquals(new Locales(['fr', 'en'], 'fr'), Locales::configured());
    }

    public function test_one_language_registers_no_switch_route(): void
    {
        $this->assertFalse(Route::has('localization.switch'));
    }

    public function test_web_passes_through_below_two_languages_and_follows_languages_set_after_boot(): void
    {
        Route::middleware('web')->get('plain', static fn (): string => app()->getLocale());

        $this->withHeaders(['Accept-Language' => 'fr'])->get('/plain')->assertOk()->assertContent('en');

        config(['localization.locales' => ['en', 'fr']]);

        $this->withHeaders(['Accept-Language' => 'fr'])->get('/plain')->assertOk()->assertContent('fr');
    }

    protected function withoutWebGroup(Application $app): void
    {
        $app->afterResolving(Kernel::class, static fn (HttpKernel $kernel) => $kernel->setMiddlewareGroups(['api' => []]));
    }

    #[DefineEnvironment('withoutWebGroup')]
    public function test_an_app_without_a_web_group_is_told_instead_of_losing_the_middleware(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('The [web] middleware group has not been defined.');

        $this->app->make(Kernel::class);
    }

    public function test_one_language_lists_none_and_offers_none(): void
    {
        $this->assertSame([], $this->localization()->languages());
        $this->assertNull($this->localization()->suggestion());
    }
}
