<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Tests;

use LogicTapcraft\Sources\PathKey;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;

/** LogicTapcraft\Sources\PathKey: a name as a rule's path names it, the same on every host. */
final class PathKeyTest extends TestCase
{
    /** @return iterable<string, array{string, string}> */
    public static function names(): iterable
    {
        yield 'a plain name' => ['Travis', 'Travis'];
        yield 'a space' => ['La Salle', 'La_Salle'];
        yield 'an accented letter, as its plain one' => ['Doña Ana', 'Dona_Ana'];
        yield 'several, and a capital' => ['Évangéline Ñuñoa', 'Evangeline_Nunoa'];
        yield 'a mark, and marks at either end' => ["  O'Brien.  ", 'O_Brien'];
        yield 'a medicine' => ['Lorazepam | Injection', 'Lorazepam_Injection'];
        yield 'a car' => ['Ford | F-150 | 2021', 'Ford_F_150_2021'];
        yield 'a stroke' => ['Łódź', 'Lodz'];
        yield 'a letter it does not know is a mark' => ['Æbelø', 'belo'];
    }

    #[Test]
    #[DataProvider('names')]
    public function aNameIsKeyedAsARuleNamesIt(string $name, string $key): void
    {
        self::assertSame($key, PathKey::of($name));
    }
}
