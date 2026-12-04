<?php

/**
 * Copyright (c) 2021-present, Emile Silas Sare
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace PHPUtils;

use stdClass;

/**
 * Class Json.
 *
 * What a PHP value is once a JSON reader has it, where PHP alone cannot say.
 *
 * A PHP array is a list or a map, and an empty one is both: `json_encode([])` writes `[]`, which a
 * reader expecting a map refuses or misreads. Where a writer means a map, it says so here, so an
 * empty one is `{}` like any other map; {@see Store\Map} and
 * {@see Traits\ArrayCapableTrait::$json_empty_array_is_object} do the same for the objects that
 * carry their data, and this is that rule for a value a writer builds itself.
 */
final class Json
{
	/**
	 * A map, written as a JSON object even when empty.
	 *
	 * Its keys are kept as they are, integers included: `[3 => 'x']` is `{"3":"x"}` and not a
	 * list, since a map whose keys happen to be numbers is still a map.
	 *
	 * @param array<array-key, mixed> $map
	 */
	public static function map(array $map): stdClass
	{
		return (object) $map;
	}

	/**
	 * A map of maps: each value written as a JSON object, and the whole as one, both even empty.
	 *
	 * @param array<array-key, array<array-key, mixed>> $maps
	 */
	public static function maps(array $maps): stdClass
	{
		return self::map(\array_map(self::map(...), $maps));
	}
}
