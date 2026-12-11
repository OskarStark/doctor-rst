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
use App\Value\RuleGroup;
use App\Value\Violation;
use App\Value\ViolationInterface;
use Symfony\Component\Finder\Finder;

#[Description('Report all .rst.inc files which are not included anywhere in the documentation.')]
final class NoUnusedIncFiles extends AbstractRule implements DirectoryContentRule
{
    public static function getGroups(): array
    {
        return [
            RuleGroup::Symfony(),
        ];
    }

    /**
     * @return ViolationInterface[]
     */
    public function check(Finder $finder, string $analyzeDir): array
    {
        $incFiles = [];
        $referencedFiles = [];

        // Collect all .rst.inc files
        foreach ($finder as $file) {
            if (!str_ends_with($file->getFilename(), '.rst.inc')) {
                continue;
            }

            $relativePath = $file->getRelativePathname();
            $incFiles[str_replace('\\', '/', $relativePath)] = (string) $file->getRealPath();
        }

        if ([] === $incFiles) {
            return [];
        }

        // Scan all .rst and .rst.inc files for include/literalinclude directives
        foreach ($finder as $file) {
            $realPath = $file->getRealPath();

            if (false === $realPath) {
                continue;
            }

            $content = file_get_contents($realPath);

            if (false === $content) {
                continue;
            }

            // Match include and literalinclude directives
            // Pattern: .. include:: path or .. literalinclude:: path
            if (preg_match_all('/^[ \t]*\.\.[ \t]+(?:include|literalinclude)::[ \t]*(.+)$/m', $content, $matches)) {
                foreach ($matches[1] as $includePath) {
                    $includePath = trim($includePath);

                    // Handle absolute paths (starting with /)
                    if (str_starts_with($includePath, '/')) {
                        $absolutePath = $analyzeDir.$includePath;
                    } else {
                        // Handle relative paths
                        $absolutePath = \dirname($realPath).'/'.$includePath;
                    }

                    $referencedPath = realpath($absolutePath);

                    if (false !== $referencedPath) {
                        $referencedFiles[$referencedPath] = true;
                    }
                }
            }
        }

        $violations = [];

        // Find unused .inc files
        foreach ($incFiles as $relativePath => $absolutePath) {
            if (!isset($referencedFiles[$absolutePath])) {
                $violations[] = Violation::from(
                    \sprintf('The file "%s" is not included anywhere and should be removed.', $relativePath),
                    $absolutePath,
                    1,
                    '',
                );
            }
        }

        return $violations;
    }
}
