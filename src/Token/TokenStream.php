<?php

declare(strict_types=1);

namespace chrisjenkinson\StructuredDocumentParser\Token;

use Countable;
use LogicException;
use RuntimeException;

class TokenStream implements Countable
{
    /**
     * @var TokenInterface[]
     */
    private array $tokens = [];

    private int $current = 0;

    public function __toString(): string
    {
        return implode("\n", array_slice($this->tokens, $this->current));
    }

    public function add(TokenInterface $token): void
    {
        $this->tokens[] = $token;
    }

    public function count(): int
    {
        $remaining = count($this->tokens) - $this->current;
        if ($remaining < 0) {
            throw new LogicException('Token cursor is past the end of the stream.');
        }

        return $remaining;
    }

    public function lookAhead(int $distance = 1): ?TokenInterface
    {
        return $this->tokens[$this->current + $distance] ?? null;
    }

    public function consumeToken(): TokenInterface
    {
        if (!$this->getCurrentToken()) {
            throw new RuntimeException('End of token stream');
        }

        return $this->tokens[$this->current++];
    }

    public function getCurrentToken(): ?TokenInterface
    {
        return $this->tokens[$this->current] ?? null;
    }

    /**
     * @return true
     */
    public function expectTokenType(string $expectedType): bool
    {
        $currentToken = $this->getCurrentToken();

        if (null === $currentToken) {
            throw new RuntimeException(sprintf('No more tokens; expected %s', $expectedType));
        }

        if ($expectedType !== $currentToken->getType()) {
            throw new RuntimeException(
                sprintf('Token type is %s; expected %s', $currentToken->getType(), $expectedType)
            );
        }

        return true;
    }

    /**
     * @param string[] $expectedTypes
     *
     * @return true
     */
    public function expectTokenTypes(array $expectedTypes): bool
    {
        $currentToken = $this->getCurrentToken();

        if (null === $currentToken) {
            throw new RuntimeException(sprintf('No more tokens; expected any of %s', implode(', ', $expectedTypes)));
        }

        $expected = array_filter($expectedTypes, static fn ($expectedType) => $expectedType === $currentToken->getType());

        if (count($expected) >= 1) {
            return true;
        }

        throw new RuntimeException(
            sprintf('Token type is %s; expected any of %s', $currentToken->getType(), implode(', ', $expectedTypes))
        );
    }
}
