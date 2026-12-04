<?php

/**
 * Copyright (c) 2021-present, Emile Silas Sare
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PHPUtils\Tests;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use PHPUtils\Json;

/**
 * A map a writer builds, written as a JSON object even when empty.
 *
 * @internal
 */
#[CoversClass(Json::class)]
final class JsonTest extends TestCase
{
	public function testAnEmptyMapIsAnObject(): void
	{
		self::assertSame('{}', \json_encode(Json::map([])));
		self::assertSame('{"a":{}}', \json_encode(['a' => Json::map([])]));
	}

	public function testAMapIsAnObjectWhateverItsKeys(): void
	{
		self::assertSame('{"a":1,"b":[1,2]}', \json_encode(Json::map(['a' => 1, 'b' => [1, 2]])));
		// Keys that are numbers, even 0 to n: a map still, never read as a list.
		self::assertSame('{"0":"x","1":"y"}', \json_encode(Json::map(['x', 'y'])));
	}

	public function testAMapOfMapsIsObjectsAllTheWayDown(): void
	{
		self::assertSame('{}', \json_encode(Json::maps([])));
		self::assertSame('{"web":{},"api":{"a":1}}', \json_encode(Json::maps(['web' => [], 'api' => ['a' => 1]])));
	}
}
