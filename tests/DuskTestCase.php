<?php

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use RuntimeException;

abstract class DuskTestCase extends BaseTestCase
{
    /** Refuse unsafe targets before DatabaseMigrations can run. */
    public function createApplication()
    {
        $app = parent::createApplication();
        $host = parse_url((string) config('app.url'), PHP_URL_HOST);
        $database = realpath((string) config('database.connections.sqlite.database'));
        $expected = realpath(database_path('dusk.sqlite'));

        if (! in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            || ! in_array($app->environment(), ['local', 'testing'], true)
            || config('database.default') !== 'sqlite'
            || ! $database || ! $expected || $database !== $expected
            || config('database.connections.sqlite.url')) {
            throw new RuntimeException('Dusk hanya boleh berjalan pada loopback dan database/dusk.sqlite khusus tes.');
        }

        return $app;
    }

    /**
     * Prepare for Dusk test execution.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            static::startChromeDriver(['--port=9515']);
        }
    }

    /**
     * Create the RemoteWebDriver instance.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=600,1000',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        if ($binary = env('DUSK_CHROME_BINARY')) {
            $options->setBinary($binary);
        }
        $downloads = storage_path('app/dusk-downloads');
        if (! is_dir($downloads)) {
            mkdir($downloads, 0777, true);
        }
        $options->setExperimentalOption('prefs', [
            'download.default_directory' => realpath($downloads),
            'download.prompt_for_download' => false,
        ]);

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }
}
