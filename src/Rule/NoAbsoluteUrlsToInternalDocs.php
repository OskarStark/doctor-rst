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
use App\Rst\Value\LinkDefinition;
use App\Value\Lines;
use App\Value\NullViolation;
use App\Value\RuleGroup;
use App\Value\Violation;
use App\Value\ViolationInterface;
use Symfony\Component\OptionsResolver\Exception\InvalidOptionsException;
use Symfony\Component\OptionsResolver\Options;
use Symfony\Component\OptionsResolver\OptionsResolver;

#[Description('Ensure absolute urls pointing to the documentation itself are not used, use :ref: or :doc: instead. Configure regular expressions matching the urls of the documentation with "patterns" and exceptions (e.g. third-party docs hosted on the same domain) with "allowed_patterns".')]
#[InvalidExample('.. _`value resolvers`: https://symfony.com/doc/current/controller/value_resolver.html')]
#[ValidExample(':ref:`value resolvers <managing-value-resolvers>`')]
final class NoAbsoluteUrlsToInternalDocs extends AbstractRule implements Configurable, LineContentRule
{
    /**
     * @var list<string>
     */
    private array $patterns = [];

    /**
     * @var list<string>
     */
    private array $allowedPatterns = [];

    public function configureOptions(OptionsResolver $resolver): OptionsResolver
    {
        // the allowed types ensure a list of strings before the normalizer runs
        $validate = static function (Options $options, array $patterns): array {
            /** @var string[] $patterns */
            foreach ($patterns as $pattern) {
                if (false === @preg_match($pattern, '')) {
                    throw new InvalidOptionsException(\sprintf('The pattern "%s" is not a valid regular expression.', $pattern));
                }
            }

            return array_values($patterns);
        };

        $resolver
            ->setDefault('patterns', [])
            ->setAllowedTypes('patterns', 'string[]')
            ->setNormalizer('patterns', $validate)
            ->setDefault('allowed_patterns', [])
            ->setAllowedTypes('allowed_patterns', 'string[]')
            ->setNormalizer('allowed_patterns', $validate);

        return $resolver;
    }

    public function setOptions(array $options): void
    {
        $resolver = $this->configureOptions(new OptionsResolver());

        $resolvedOptions = $resolver->resolve($options);

        /** @var list<string> $patterns */
        $patterns = $resolvedOptions['patterns'];
        $this->patterns = $patterns;

        /** @var list<string> $allowedPatterns */
        $allowedPatterns = $resolvedOptions['allowed_patterns'];
        $this->allowedPatterns = $allowedPatterns;
    }

    public static function getGroups(): array
    {
        return [RuleGroup::Symfony()];
    }

    public function check(Lines $lines, int $number, string $filename): ViolationInterface
    {
        if ([] === $this->patterns) {
            return NullViolation::create();
        }

        $lines->seek($number);
        $line = $lines->current();

        if ($line->isBlank()) {
            return NullViolation::create();
        }

        foreach (self::extractUrls($line->raw()->toString(), RstParser::isLinkDefinition($line)) as $url) {
            if (!$this->isInternal($url)) {
                continue;
            }

            return Violation::from(
                \sprintf('Please use :ref: or :doc: instead of the absolute url "%s"', $url),
                $filename,
                $number + 1,
                $line,
            );
        }

        return NullViolation::create();
    }

    /**
     * @return list<string>
     */
    private static function extractUrls(string $line, bool $isLinkDefinition): array
    {
        if ($isLinkDefinition) {
            return [trim(LinkDefinition::fromLine($line)->url()->value())];
        }

        // inline links like `Text <https://example.com>`_ or `Text <https://example.com>`__
        preg_match_all('/<(https?:\/\/[^>\s]+)>`_{1,2}/', $line, $matches);

        return $matches[1];
    }

    private function isInternal(string $url): bool
    {
        if (array_any($this->allowedPatterns, static fn (string $pattern): bool => 1 === preg_match($pattern, $url))) {
            return false;
        }

        return array_any($this->patterns, static fn (string $pattern): bool => 1 === preg_match($pattern, $url));
    }
}
