<?php

declare(strict_types=1);

namespace Parisek\LintKit\Tests\Unit;

use Parisek\LintKit\Core\Twig\Rules\ComponentContentScopeRule;
use Parisek\LintKit\Core\Twig\Rules\EmptyAltRule;
use Parisek\LintKit\Twig\Preset;
use Parisek\LintKit\Core\Twig\Rules\TranslationThemeNameRule;
use Parisek\LintKit\Core\Twig\Rules\UnguardedOutputRule;
use PHPUnit\Framework\TestCase;
use TwigCsFixer\Rules\Node\NodeRuleInterface;
use TwigCsFixer\Environment\StubbedEnvironment;
use TwigCsFixer\Report\Violation;
use TwigCsFixer\Rules\RuleInterface;
use TwigCsFixer\Ruleset\Ruleset;
use TwigCsFixer\Runner\Linter;
use TwigCsFixer\Token\Tokenizer;

final class PresetTest extends TestCase
{
    private const TEMPLATES = __DIR__ . '/../Fixtures/Twig';
    private const COMPONENTS = __DIR__ . '/../Fixtures/Twig/definitions';

    /**
     * @param array<string, mixed> $options
     *
     * @return list<class-string>
     */
    private function ruleClasses(array $options): array
    {
        $config = Preset::config($options + ['templates' => [self::TEMPLATES], 'componentRoots' => [self::COMPONENTS]]);

        return array_map(
            static fn (RuleInterface|NodeRuleInterface $rule): string => $rule::class,
            $config->getRuleset()->getRules()
        );
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return list<string>
     */
    private function extraRoots(array $options): array
    {
        $config = Preset::config($options + ['templates' => [self::TEMPLATES], 'componentRoots' => [self::COMPONENTS]]);
        foreach ($config->getRuleset()->getRules() as $rule) {
            if ($rule instanceof UnguardedOutputRule) {
                return (new \ReflectionProperty($rule, 'extraRoots'))->getValue($rule);
            }
        }

        $this->fail('UnguardedOutputRule is not registered.');
    }

    /**
     * The old config.php needed one `require_once` and one `addRule()` for each rule, and a rule with
     * only one of the two silently never ran. Autoload removes the first. This test guards the second:
     * every rule class in the Core folder must be registered.
     */
    public function testEveryCoreRuleClassIsRegistered(): void
    {
        $registered = $this->ruleClasses(['themeName' => 'my-theme']);

        $missing = [];
        foreach (glob(__DIR__ . '/../../src/Core/Twig/Rules/*Rule.php') ?: [] as $file) {
            $class = 'Parisek\\LintKit\\Core\\Twig\\Rules\\' . basename($file, '.php');
            if (!\in_array($class, $registered, true)) {
                $missing[] = $class;
            }
        }

        $this->assertSame([], $missing, 'These Core rules exist but the preset does not register them.');
        $this->assertContains(EmptyAltRule::class, $registered);
    }

    public function testTheThemeNameRuleRunsOnlyWithAThemeName(): void
    {
        $this->assertNotContains(TranslationThemeNameRule::class, $this->ruleClasses([]));
        $this->assertContains(TranslationThemeNameRule::class, $this->ruleClasses(['themeName' => 'my-theme']));
    }

    /**
     * The rule used to belong to the WordPress set. A Drupal project follows the same translation
     * convention, so it is a Core rule now, and the WordPress set no longer needs a theme name.
     */
    public function testTheWordPressSetDoesNotNeedAThemeName(): void
    {
        $classes = $this->ruleClasses(['sets' => ['core', 'wordpress']]);

        $this->assertNotContains(TranslationThemeNameRule::class, $classes);
    }

    public function testTheWordPressSetAddsTheSiteRoot(): void
    {
        $this->assertSame([], $this->extraRoots([]));
        $this->assertSame(['site'], $this->extraRoots(['sets' => ['core', 'wordpress']]));
    }

    /**
     * Without the option the rule warns and names the option. With it, only the named global passes.
     */
    public function testExtraGlobalsReachTheComponentContentScopeRule(): void
    {
        $directory = sys_get_temp_dir() . '/lint-kit-' . bin2hex(random_bytes(6));
        mkdir($directory . '/component/demo', 0o777, true);
        $file = $directory . '/component/demo/demo.twig';
        file_put_contents($file, "{{ form_config.action }}\n{{ page_title }}\n");

        try {
            $without = $this->scopeMessages($file, []);
            $with = $this->scopeMessages($file, ['extraGlobals' => ['form_config']]);
        } finally {
            unlink($file);
            rmdir($directory . '/component/demo');
            rmdir($directory . '/component');
            rmdir($directory);
        }

        $this->assertCount(2, $without);
        $this->assertStringContainsString('"form_config"', $without[0]);
        $this->assertStringContainsString('preset option "extraGlobals"', $without[0]);
        $this->assertCount(1, $with);
        $this->assertStringContainsString('"page_title"', $with[0]);
    }

    /**
     * @param array<string, mixed> $options
     *
     * @return list<string>
     */
    private function scopeMessages(string $file, array $options): array
    {
        $config = Preset::config($options + ['templates' => [self::TEMPLATES], 'componentRoots' => [self::COMPONENTS]]);
        $ruleset = new Ruleset();
        foreach ($config->getRuleset()->getRules() as $rule) {
            if ($rule instanceof ComponentContentScopeRule) {
                $ruleset->addRule($rule);
            }
        }

        $environment = new StubbedEnvironment();
        $report = (new Linter($environment, new Tokenizer($environment)))->run([new \SplFileInfo($file)], $ruleset);

        return array_map(static fn (Violation $violation): string => $violation->getMessage(), $report->getViolations());
    }

    public function testRemoveRulesDropsARule(): void
    {
        $this->assertNotContains(EmptyAltRule::class, $this->ruleClasses(['removeRules' => [EmptyAltRule::class]]));
    }

    public function testTemplatesAreRequired(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"templates" is required');

        Preset::config([]);
    }

    public function testATemplateDirectoryMustExist(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('is not a directory');

        Preset::config(['templates' => [self::TEMPLATES . '/does-not-exist']]);
    }

    public function testAnUnknownSetIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown rule set "drupal"');

        Preset::config(['templates' => [self::TEMPLATES], 'componentRoots' => [self::COMPONENTS], 'sets' => ['core', 'drupal']]);
    }

    public function testAnEmptyThemeNameIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"themeName" must be a non-empty string');

        Preset::config(['templates' => [self::TEMPLATES], 'componentRoots' => [self::COMPONENTS], 'themeName' => '  ']);
    }

    /**
     * Without component definitions LinkFieldShapeRule finds nothing and reports nothing. That must not
     * happen by omission.
     */
    public function testMissingComponentRootsFailLoudly(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('No component definitions can be found');

        Preset::config(['templates' => [__DIR__]]);
    }
}
