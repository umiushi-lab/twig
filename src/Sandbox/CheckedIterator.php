<?php

/*
 * This file is part of Twig.
 *
 * (c) Fabien Potencier
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Twig\Sandbox;

/**
 * Replays the items of an iterator that has been read to be checked by the sandbox.
 *
 * Unlike an array, it keeps repeated keys and keys that are not scalars.
 *
 * @internal
 */
final class CheckedIterator implements \Iterator, \Countable
{
    private $keys;
    private $values;
    private $position = 0;

    public function __construct(array $keys, array $values)
    {
        $this->keys = $keys;
        $this->values = $values;
    }

    #[\ReturnTypeWillChange]
    public function current()
    {
        return $this->values[$this->position];
    }

    #[\ReturnTypeWillChange]
    public function key()
    {
        return $this->keys[$this->position];
    }

    public function next(): void
    {
        ++$this->position;
    }

    public function rewind(): void
    {
        $this->position = 0;
    }

    public function valid(): bool
    {
        return $this->position < \count($this->keys);
    }

    public function count(): int
    {
        return \count($this->keys);
    }
}
