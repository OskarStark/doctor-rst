<?php

declare(strict_types=1);

/**
 * This file is part of DOCtor-RST.
 *
 * (c) Oskar Stark <oskarstark@googlemail.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Tests\Rule;

use App\Rule\NoAbsoluteUrlsToInternalDocs;
use App\Tests\RstSample;
use App\Tests\UnitTestCase;
use App\Value\NullViolation;
use App\Value\Violation;
use App\Value\ViolationInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;

final class NoAbsoluteUrlsToInternalDocsTest extends UnitTestCase
{
    private const array OPTIONS = [
        'patterns' => [
            '{^https?://symfony\.com/doc/}',
        ],
        'allowed_patterns' => [
            '{^https?://symfony\.com/doc/[^/]+/bundles/\w+Bundle/}',
            '{^https?://symfony\.com/doc/[^/]+/cloud/}',
        ],
    ];

    #[Test]
    #[DataProvider('validProvider')]
    #[DataProvider('invalidProvider')]
    public function check(ViolationInterface $expected, RstSample $sample): void
    {
        $rule = new NoAbsoluteUrlsToInternalDocs();
        $rule->setOptions(self::OPTIONS);

        self::assertEquals(
            $expected,
            $rule->check($sample->lines, $sample->lineNumber, 'filename'),
        );
    }

    /**
     * @return \Generator<string, array{0: ViolationInterface, 1: RstSample}>
     */
    public static function validProvider(): iterable
    {
        $validCases = [
            '',
            ':ref:`value resolvers <managing-value-resolvers>`',
            ':doc:`Routing </routing>`',
            '.. _`DOCtor-RST`: https://github.com/OskarStark/DOCtor-RST',
            '.. _`Symfony`: https://symfony.com',
            '.. _`Symfony blog`: https://symfony.com/blog/',
            '.. _`FOSRestBundle`: https://symfony.com/doc/current/bundles/FOSRestBundle/index.html',
            '.. _`DoctrineMongoDBBundle`: https://symfony.com/doc/master/bundles/DoctrineMongoDBBundle/config.html',
            '.. _`utilities to manage env vars`: https://symfony.com/doc/current/cloud/env.html',
            'see `the FOSRestBundle docs <https://symfony.com/doc/current/bundles/FOSRestBundle/index.html>`_',
            'see `DOCtor-RST <https://github.com/OskarStark/DOCtor-RST>`_',
            'the url https://symfony.com/doc/current/index.html as plain text',
        ];

        foreach ($validCases as $validCase) {
            yield $validCase => [
                NullViolation::create(),
                new RstSample($validCase),
            ];
        }
    }

    /**
     * @return \Generator<string, array{0: ViolationInterface, 1: RstSample}>
     */
    public static function invalidProvider(): iterable
    {
        $invalidCases = [
            '.. _`Deploying to Production`: https://symfony.com/doc/current/messenger.html#deploying-to-production' => 'https://symfony.com/doc/current/messenger.html#deploying-to-production',
            '.. _`Stimulus`: https://symfony.com/doc/current/frontend/encore/simple-example.html#stimulus-symfony-ux' => 'https://symfony.com/doc/current/frontend/encore/simple-example.html#stimulus-symfony-ux',
            '.. _`bundles best practices`: https://symfony.com/doc/current/bundles/best_practices.html' => 'https://symfony.com/doc/current/bundles/best_practices.html',
            '.. _value resolvers: https://symfony.com/doc/current/controller/value_resolver.html' => 'https://symfony.com/doc/current/controller/value_resolver.html',
            '.. _`value resolvers`: https://symfony.com/doc/current/controller/value_resolver.html' => 'https://symfony.com/doc/current/controller/value_resolver.html',
            '    .. _`value resolvers`: https://symfony.com/doc/7.4/controller/value_resolver.html' => 'https://symfony.com/doc/7.4/controller/value_resolver.html',
            'see `value resolvers <https://symfony.com/doc/current/controller/value_resolver.html>`_' => 'https://symfony.com/doc/current/controller/value_resolver.html',
            'see `value resolvers <https://symfony.com/doc/current/controller/value_resolver.html>`__ for details' => 'https://symfony.com/doc/current/controller/value_resolver.html',
        ];

        foreach ($invalidCases as $invalidCase => $url) {
            yield $invalidCase => [
                Violation::from(
                    \sprintf('Please use :ref: or :doc: instead of the absolute url "%s"', $url),
                    'filename',
                    1,
                    trim($invalidCase),
                ),
                new RstSample($invalidCase),
            ];
        }
    }

    #[Test]
    public function withoutConfiguredUrlsNothingIsReported(): void
    {
        $rule = new NoAbsoluteUrlsToInternalDocs();
        $rule->setOptions([]);

        $sample = new RstSample('.. _`value resolvers`: https://symfony.com/doc/current/controller/value_resolver.html');

        self::assertEquals(
            NullViolation::create(),
            $rule->check($sample->lines, $sample->lineNumber, 'filename'),
        );
    }

    #[Test]
    #[DataProvider('invalidOptionsProvider')]
    public function invalidOptionsThrow(array $options): void
    {
        $rule = new NoAbsoluteUrlsToInternalDocs();

        $this->expectException(InvalidOptionsException::class);

        $rule->setOptions($options);
    }

    /**
     * @return \Generator<string, array{0: array<string, mixed>}>
     */
    public static function invalidOptionsProvider(): iterable
    {
        yield 'patterns is not a list' => [['patterns' => '{^https://symfony\.com/doc/}']];
        yield 'invalid pattern' => [['patterns' => ['https://symfony.com/doc/']]];
        yield 'invalid allowed pattern' => [['patterns' => ['{^https://symfony\.com/doc/}'], 'allowed_patterns' => ['{unclosed']]];
    }
}
