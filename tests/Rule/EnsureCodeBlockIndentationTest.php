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

use App\Rule\EnsureCodeBlockIndentation;
use App\Tests\RstSample;
use App\Tests\UnitTestCase;
use App\Value\NullViolation;
use App\Value\Violation;
use App\Value\ViolationInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class EnsureCodeBlockIndentationTest extends UnitTestCase
{
    #[Test]
    #[DataProvider('checkProvider')]
    public function check(ViolationInterface $expected, RstSample $sample): void
    {
        self::assertEquals(
            $expected,
            new EnsureCodeBlockIndentation()->check($sample->lines, $sample->lineNumber, 'filename'),
        );
    }

    /**
     * @return \Generator<array{0: ViolationInterface, 1: RstSample}>
     */
    public static function checkProvider(): iterable
    {
        yield [
            NullViolation::create(),
            new RstSample([
                '',
                '.. code-block:: yml',
            ], 1),
        ];

        yield [
            Violation::from(
                'Please indent code block with multiple of 4 spaces, or zero. Actually 1 space(s)',
                'filename',
                2,
                '.. code-block:: yml',
            ),
            new RstSample([
                '',
                ' .. code-block:: yml',
            ], 1),
        ];

        yield [
            NullViolation::create(),
            new RstSample([
                '',
                '    .. code-block:: yml',
            ], 1),
        ];

        yield [
            Violation::from(
                'Please indent code block with multiple of 4 spaces, or zero. Actually 5 space(s)',
                'filename',
                2,
                '.. code-block:: yml',
            ),
            new RstSample([
                '',
                '     .. code-block:: yml',
            ], 1),
        ];
        yield 'code block aligned with "#." list item content' => [
            NullViolation::create(),
            new RstSample([
                '#. Install Flex as a dependency of your project:',
                '',
                '   .. code-block:: terminal',
            ], 2),
        ];

        yield 'code block aligned with "*" list item content' => [
            NullViolation::create(),
            new RstSample([
                '* When you list a file/directory hierarchy, use ``your-project/`` as the',
                '  top-level directory. E.g.',
                '',
                '  .. code-block:: text',
            ], 3),
        ];

        yield 'code block aligned with nested "1." list item content' => [
            NullViolation::create(),
            new RstSample([
                '    1. Add the following to your ``package.json`` file:',
                '',
                '       .. code-block:: json',
            ], 2),
        ];

        yield 'code block inside a configuration-block inside a list item' => [
            NullViolation::create(),
            new RstSample([
                '#. If the translation still isn\'t found, Symfony uses the ``fallbacks`` option:',
                '',
                '   .. configuration-block::',
                '',
                '       .. code-block:: yaml',
            ], 4),
        ];

        yield 'literal block aligned with list item content' => [
            NullViolation::create(),
            new RstSample([
                '* Some list item,',
                '  continued here::',
            ], 1),
        ];

        yield 'code block not aligned with list item content' => [
            Violation::from(
                'Please indent code block with 3 space(s) to align it with the content of the list item. Actually 4 space(s)',
                'filename',
                3,
                '.. code-block:: terminal',
            ),
            new RstSample([
                '#. Install Flex as a dependency of your project:',
                '',
                '    .. code-block:: terminal',
            ], 2),
        ];

        yield 'code block indented by 2 spaces outside of a list' => [
            Violation::from(
                'Please indent code block with multiple of 4 spaces, or zero. Actually 2 space(s)',
                'filename',
                3,
                '.. code-block:: yaml',
            ),
            new RstSample([
                'Some paragraph:',
                '',
                '  .. code-block:: yaml',
            ], 2),
        ];

        yield 'literal block paragraph with a stray leading space' => [
            Violation::from(
                'Please indent code block with multiple of 4 spaces, or zero. Actually 1 space(s)',
                'filename',
                2,
                'define the accessors and mutators of that property explicitly::',
            ),
            new RstSample([
                'use the ``WithAccessors`` attribute to',
                ' define the accessors and mutators of that property explicitly::',
            ], 1),
        ];
    }
}
