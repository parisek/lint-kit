<?php

declare(strict_types=1);

namespace Parisek\LintKit\Tests\Unit;

use Parisek\LintKit\Tests\Support\PhpStanLint;
use Parisek\LintKit\WordPress\PHPStan\PostTypeJsonCacheMeta;
use PHPUnit\Framework\TestCase;

/**
 * Runs the WordPress set for PHPStan (wordpress.neon) over its fixtures.
 *
 * Every PHP fixture carries an `Expected:` line. The count is per identifier, because a fixture has
 * findings of other rules and of PHPStan itself. The repository installs no WordPress stub, so a
 * green run also proves that the set needs none.
 */
final class WordPressPhpStanTest extends TestCase
{
    private const FIXTURES = __DIR__ . '/../Fixtures/PHPStan/WordPress';

    public function testEveryFixtureMatchesItsExpectation(): void
    {
        $found = PhpStanLint::run('phpstan-wordpress.neon');

        $expected = [];
        $actual = [];
        foreach ($this->fixtures() as $file) {
            $name = basename($file);
            $expectation = PhpStanLint::expectation((string) file_get_contents($file));
            $this->assertNotNull($expectation, \sprintf('%s has no Expected: line.', $name));

            $expected[$expectation['identifier']] = $expectation['errors'];
            $actual[$expectation['identifier']] = \count(array_filter(
                $found[$file] ?? [],
                static fn (array $row): bool => $row['identifier'] === $expectation['identifier']
            ));
        }
        ksort($expected);
        ksort($actual);

        $this->assertSame($expected, $actual);
    }

    /**
     * A rule class that the neon file does not register never runs, and a rule without a fixture is
     * not tested. Each rule class must have both.
     */
    public function testEveryRuleClassIsRegisteredAndHasAFixture(): void
    {
        $neon = (string) file_get_contents(__DIR__ . '/../../wordpress.neon');
        $covered = [];
        foreach ($this->fixtures() as $file) {
            $covered[] = PhpStanLint::expectation((string) file_get_contents($file))['identifier'] ?? '';
        }

        $classes = glob(__DIR__ . '/../../src/WordPress/PHPStan/Rules/*Rule.php') ?: [];
        $this->assertNotSame([], $classes);
        foreach ($classes as $file) {
            $class = basename($file, '.php');
            $this->assertStringContainsString('class: Parisek\\LintKit\\WordPress\\PHPStan\\Rules\\' . $class . "\n", $neon);
            $this->assertContains('portadesign.wp.' . lcfirst(substr($class, 0, -\strlen('Rule'))), $covered, $class . ' has no fixture.');
        }
    }

    /**
     * The count of the fixture is also two when the exemption of `branch` does not work: then the third
     * class fails instead of the second. The messages show which class failed.
     */
    public function testTheExemptionDecidesWhichClassFails(): void
    {
        $found = PhpStanLint::run('phpstan-wordpress.neon');
        $base = (string) realpath(self::FIXTURES . '/starter_theme/classes/Base.php');
        $messages = array_column($found[$base] ?? [], 'message');

        $this->assertCount(2, $messages);
        $this->assertStringContainsString("is missing 'reference'.", $messages[0]);
        $this->assertStringContainsString("lists 'branch', which", $messages[1]);
    }

    public function testAChangedPostTypeFileClearsTheResultCache(): void
    {
        $neon = (string) file_get_contents(__DIR__ . '/../../wordpress.neon');
        $this->assertMatchesRegularExpression('/PostTypeJsonCacheMeta\n(?:.*\n)*?\s+tags: \[phpstan\.resultCacheMetaExtension\]/', $neon);

        $theme = sys_get_temp_dir() . '/lint-kit-cache-' . bin2hex(random_bytes(6));
        $file = $theme . '/templates/reference/reference.json';
        mkdir(\dirname($file), 0o777, true);
        try {
            file_put_contents($file, '{"supports": ["editor"]}');
            $before = (new PostTypeJsonCacheMeta($theme))->getHash();
            $this->assertSame($before, (new PostTypeJsonCacheMeta($theme . '/'))->getHash());
            file_put_contents($file, '{"supports": ["title"]}');
            $this->assertNotSame($before, (new PostTypeJsonCacheMeta($theme))->getHash());
        } finally {
            unlink($file);
            rmdir(\dirname($file));
            rmdir($theme . '/templates');
            rmdir($theme);
        }
    }

    public function testAnExemptionWithoutAnEditorPostTypeIsReported(): void
    {
        $found = PhpStanLint::run('phpstan-wordpress-unknown-exemption.neon');
        $base = (string) realpath(self::FIXTURES . '/starter_theme/classes/Base.php');

        $this->assertStringContainsString("articlePostTypesExempt names 'brnach'", $found[$base][0]['message'] ?? '');
    }

    public function testWithoutAThemeNameThePrefixRuleReportsNothing(): void
    {
        $found = PhpStanLint::run('phpstan-wordpress-unknown-exemption.neon');

        $this->assertNotSame([], $found);
        $this->assertNotContains('portadesign.wp.functionPrefix', array_column(array_merge(...array_values($found)), 'identifier'));
    }

    /**
     * phpstan/extension-installer loads the files of `extra.phpstan.includes`. The WordPress set must
     * not be one of them, or a Drupal project gets it.
     */
    public function testTheSetIsNotAnnouncedToTheExtensionInstaller(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true);

        $this->assertArrayNotHasKey('phpstan', $composer['extra'] ?? []);
    }

    /**
     * @return list<string>
     */
    private function fixtures(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator((string) realpath(self::FIXTURES), \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && 'php' === $file->getExtension()) {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
