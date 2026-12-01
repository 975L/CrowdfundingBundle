<?php

/*
 * (c) 2026: 975L <contact@975l.com>
 * (c) 2026: Laurent Marquet <laurent.marquet@laposte.net>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace c975L\CrowdfundingBundle\Mcp;

use Mcp\Server\Exception\ToolCallException;

// The days the campaign tools read, typed by the agent as YYYY-MM-DD
trait McpDayTrait
{
    // A day typed by the agent, null when none or empty, refused when it is no real day
    private static function day(?string $day): ?\DateTimeImmutable
    {
        $day = trim((string) $day);
        if ('' === $day) {
            return null;
        }
        $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $day);

        return false !== $parsed && $parsed->format('Y-m-d') === $day ? $parsed : throw new ToolCallException('The day is written YYYY-MM-DD.');
    }
}
