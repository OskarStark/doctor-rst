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

namespace App\Rule;

use App\Attribute\Rule\Description;
use App\Attribute\Rule\InvalidExample;
use App\Attribute\Rule\ValidExample;
use App\Rst\RstParser;
use App\Value\Line;
use App\Value\Lines;
use App\Value\NullViolation;
use App\Value\RuleGroup;
use App\Value\Violation;
use App\Value\ViolationInterface;

#[Description('Ensure code blocks are indented by a multiple of 4 spaces relative to their parent, or aligned with the content of the list item they belong to.')]
#[InvalidExample('   .. code-block:: yaml')]
#[ValidExample('    .. code-block:: yaml')]
#[ValidExample(<<<'RST'
    #. Install the package:

       .. code-block:: terminal

           $ composer require symfony/flex
    RST)]
class EnsureCodeBlockIndentation extends AbstractRule implements LineContentRule
{
    private const string LIST_ITEM_PATTERN = '/^\s*(?:[*+-]|#\.|\d+\.|\d+\)|\(\d+\)|[A-Za-z][.)])\s+(?=\S)/';

    public static function getGroups(): array
    {
        return [
            RuleGroup::Symfony(),
        ];
    }

    public function check(Lines $lines, int $number, string $filename): ViolationInterface
    {
        $lines->seek($number);
        $line = $lines->current();

        if (!RstParser::directiveIs($line, RstParser::DIRECTIVE_CODE_BLOCK)) {
            return NullViolation::create();
        }

        $spaces = $line->indention();

        if (0 === $spaces) {
            return NullViolation::create();
        }

        $parent = self::findParent($lines, $number, $spaces);

        if ($parent instanceof Line) {
            $listItemContentOffset = self::listItemContentOffset($parent);

            if (null !== $listItemContentOffset) {
                if ($spaces === $listItemContentOffset) {
                    return NullViolation::create();
                }

                return Violation::from(
                    \sprintf(
                        'Please indent code block with %d space(s) to align it with the content of the list item. Actually %d space(s)',
                        $listItemContentOffset,
                        $spaces,
                    ),
                    $filename,
                    $number + 1,
                    $line,
                );
            }

            if ($parent->isDirective() && 0 === (($spaces - $parent->indention()) % 4)) {
                return NullViolation::create();
            }
        }

        if (0 === ($spaces % 4)) {
            return NullViolation::create();
        }

        return Violation::from(
            \sprintf(
                'Please indent code block with multiple of 4 spaces, or zero. Actually %d space(s)',
                $spaces,
            ),
            $filename,
            $number + 1,
            $line,
        );
    }

    /**
     * Returns the nearest previous non-blank line, which is less indented than the code block.
     */
    private static function findParent(Lines $lines, int $number, int $spaces): ?Line
    {
        for ($i = $number - 1; 0 <= $i; --$i) {
            $lines->seek($i);
            $line = $lines->current();

            if ($line->isBlank()) {
                continue;
            }

            if ($line->indention() < $spaces) {
                return $line;
            }
        }

        return null;
    }

    private static function listItemContentOffset(Line $line): ?int
    {
        if (1 !== preg_match(self::LIST_ITEM_PATTERN, $line->raw()->toString(), $matches)) {
            return null;
        }

        return mb_strlen($matches[0]);
    }
}
