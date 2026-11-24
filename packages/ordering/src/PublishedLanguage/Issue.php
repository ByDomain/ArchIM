<?php

declare(strict_types=1);

namespace ByDomain\ArchIM\Ordering\PublishedLanguage;

use Assert\Assertion;

/** A problem a fulfiller found while fulfilling an order; an ERROR in a cancelled order means the order failed. */
final readonly class Issue
{
    /** @param array<string, mixed> $context */
    public function __construct(
        public string $code,
        public IssueSeverity $severity,
        public \DateTimeImmutable $foundAt,
        public array $context = [],
    ) {
        Assertion::notBlank(trim($code), 'Issue code must not be empty');
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $code, \DateTimeImmutable $foundAt, array $context = []): self
    {
        return new self($code, IssueSeverity::WARNING, $foundAt, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $code, \DateTimeImmutable $foundAt, array $context = []): self
    {
        return new self($code, IssueSeverity::ERROR, $foundAt, $context);
    }

    /** @param array{code: string, severity: string, foundAt: string, context?: array<string, mixed>} $issue */
    public static function fromArray(array $issue): self
    {
        return new self($issue['code'], IssueSeverity::from($issue['severity']), new \DateTimeImmutable($issue['foundAt']), $issue['context'] ?? []);
    }

    /** @return array{code: string, severity: string, foundAt: string, context: array<string, mixed>} */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'severity' => $this->severity->value,
            'foundAt' => $this->foundAt->format(\DATE_ATOM),
            'context' => $this->context,
        ];
    }

    public function isError(): bool
    {
        return $this->severity === IssueSeverity::ERROR;
    }

    /**
     * @param list<self> $issues
     *
     * @return list<array{code: string, severity: string, foundAt: string, context: array<string, mixed>}>
     */
    public static function listToArray(array $issues): array
    {
        return array_map(static fn(self $issue): array => $issue->toArray(), $issues);
    }

    /**
     * @param list<array{code: string, severity: string, foundAt: string, context?: array<string, mixed>}> $issues
     *
     * @return list<self>
     */
    public static function listFromArray(array $issues): array
    {
        return array_map(self::fromArray(...), $issues);
    }
}
