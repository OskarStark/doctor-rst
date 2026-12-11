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
use Symfony\Component\OptionsResolver\OptionsResolver;

#[Description('Ensure absolute urls pointing to the documentation itself are not used, use :ref: or :doc: instead. Configure the url prefixes of the documentation with "urls" and exceptions (e.g. third-party docs hosted on the same domain) with "allowed_urls". Both accept "*" as a wildcard for a single path segment, e.g. "https://symfony.com/doc/*/bundles/*Bundle/".')]
#[InvalidExample('.. _`value resolvers`: https://symfony.com/doc/current/controller/value_resolver.html')]
#[ValidExample(':ref:`value resolvers <managing-value-resolvers>`')]
final class NoAbsoluteUrlsToInternalDocs extends AbstractRule implements Configurable, LineContentRule
{
    /**
     * @var list<string>
     */
    private array $urls = [];

    /**
     * @var list<string>
     */
    private array $allowedUrls = [];

    public function configureOptions(OptionsResolver $resolver): OptionsResolver
    {
        $resolver
            ->setDefault('urls', [])
            ->setAllowedTypes('urls', 'string[]')
            ->setDefault('allowed_urls', [])
            ->setAllowedTypes('allowed_urls', 'string[]');

        return $resolver;
    }

    public function setOptions(array $options): void
    {
        $resolver = $this->configureOptions(new OptionsResolver());

        $resolvedOptions = $resolver->resolve($options);

        /** @var string[] $urls */
        $urls = $resolvedOptions['urls'];
        $this->urls = array_values($urls);

        /** @var string[] $allowedUrls */
        $allowedUrls = $resolvedOptions['allowed_urls'];
        $this->allowedUrls = array_values($allowedUrls);
    }

    public static function getGroups(): array
    {
        return [RuleGroup::Symfony()];
    }

    public function check(Lines $lines, int $number, string $filename): ViolationInterface
    {
        if ([] === $this->urls) {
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
        if (array_any($this->allowedUrls, static fn (string $allowedUrl): bool => self::startsWith($url, $allowedUrl))) {
            return false;
        }

        return array_any($this->urls, static fn (string $internalUrl): bool => self::startsWith($url, $internalUrl));
    }

    // The prefix may contain "*" as a wildcard for a single path segment,
    // e.g. "https://symfony.com/doc/*/bundles/*Bundle/".
    private static function startsWith(string $url, string $prefix): bool
    {
        if (!str_contains($prefix, '*')) {
            return str_starts_with($url, $prefix);
        }

        $pattern = str_replace('\*', '[^/]*', preg_quote($prefix, '#'));

        return 1 === preg_match('#^'.$pattern.'#', $url);
    }
}
