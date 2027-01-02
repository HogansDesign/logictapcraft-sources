<?php

// SPDX-License-Identifier: Apache-2.0
// Copyright 2026 James F. Hogan, Jr.

declare(strict_types=1);

namespace LogicTapcraft\Sources\Backend;

use InvalidArgumentException;
use Throwable;

/**
 * A setting of the config's `sources` that can't be used. Its message says what is wrong and may quote the value it refused, so with
 * debug off a log is given its class alone. $setting is the setting's name, never its value: a log may say it whatever debug is.
 */
final class SettingRefused extends InvalidArgumentException
{
    /** @param string $setting where it is in the config, as sources.weather.counties; more than one unknown setting, each after a comma */
    public function __construct(public readonly string $setting, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, previous: $previous);
    }
}
