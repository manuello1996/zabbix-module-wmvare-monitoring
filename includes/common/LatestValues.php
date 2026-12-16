<?php declare(strict_types = 0);

// Generated from zabbix-module-common. Edit the central source, then synchronize.
namespace Modules\VMwareMonitoring\Includes\Common;

use API;
use CSettingsHelper;
use Manager;

final class LatestValues {
	private const BATCH_SIZE = 500;
	private const RECENT_SECONDS = 900;

	// PHP request lifetime only. Always recheck API visibility before reusing a value.
	private static array $cache = [];

	/** Item.get for module queries requesting the latest value and/or timestamp. */
	public static function get(array $options): array {
		$output = $options['output'] ?? null;
		if (!is_array($output) || !array_intersect(['lastclock', 'lastvalue'], $output)
				|| array_intersect(['prevvalue', 'lastns'], $output)
				|| (int) ($options['limit'] ?? 0) === 1
				|| !defined('AGGREGATE_LAST') || !is_callable([Manager::class, 'History'])) {
			return API::Item()->get($options) ?: [];
		}

		// Preserve the entire API scope, including permissions, filters, ordering and related objects.
		$metadata = $options;
		$metadata['output'] = array_values(array_unique(array_merge(
			array_diff($output, ['lastclock', 'lastvalue']), ['itemid', 'value_type']
		)));
		$items = API::Item()->get($metadata);
		if (!$items) {
			return [];
		}

		$pending = [];
		foreach ($items as $item) {
			// Leave binary encoding and special value types to Item.get.
			if (!isset($item['itemid'], $item['value_type']) || !in_array((int) $item['value_type'],
					[ITEM_VALUE_TYPE_FLOAT, ITEM_VALUE_TYPE_UINT64, ITEM_VALUE_TYPE_STR, ITEM_VALUE_TYPE_TEXT], true)) {
				return API::Item()->get($options) ?: [];
			}
			if (array_key_exists($item['itemid'], self::$cache)) {
				continue;
			}
			$pending[$item['itemid']] = [
				'itemid' => $item['itemid'], 'value_type' => $item['value_type'], 'source' => 'history'
			];
		}

		if ($pending) {
			$values = self::read($pending);
			if ($values === null) {
				return API::Item()->get($options) ?: [];
			}
			foreach ($pending as $id => $item) {
				self::$cache[$id] = $values[$id] ?? null;
			}
		}

		$fields = array_flip($output);
		foreach ($items as &$item) {
			$row = self::$cache[$item['itemid']];
			if (isset($fields['lastclock'])) {
				$item['lastclock'] = (string) ($row['clock'] ?? '0');
			}
			if (isset($fields['lastvalue'])) {
				$numeric = in_array((int) $item['value_type'], [ITEM_VALUE_TYPE_FLOAT, ITEM_VALUE_TYPE_UINT64], true);
				$item['lastvalue'] = (string) ($row['value'] ?? ($numeric ? '0' : ''));
			}
			if (!isset($fields['itemid'])) {
				unset($item['itemid']);
			}
			if (!isset($fields['value_type'])) {
				unset($item['value_type']);
			}
		}
		unset($item);

		return $items;
	}

	private static function read(array $items): ?array {
		$history = Manager::History();
		if (!is_callable([$history, 'getAggregatedValues'])) {
			return null;
		}

		$period = timeUnitToSeconds(CSettingsHelper::get(CSettingsHelper::HISTORY_PERIOD));
		$now = time();
		// Item.get uses an exclusive cutoff. AGGREGATE_LAST includes its lower bound.
		$from = $now - $period + 1;
		$recent = max($from, $now - self::RECENT_SECONDS + 1);
		$values = [];

		foreach (array_chunk($items, self::BATCH_SIZE, true) as $batch) {
			$rows = $history->getAggregatedValues(array_values($batch), AGGREGATE_LAST, $recent);
			if ($rows === null) {
				return null;
			}
			$values += $rows;

			// Slow polls and unchanged-value heartbeats still need the full display period.
			if ($recent > $from) {
				$missing = array_diff_key($batch, $rows);
				if ($missing) {
					$older = $history->getAggregatedValues(array_values($missing), AGGREGATE_LAST, $from, $recent - 1);
					if ($older === null) {
						return null;
					}
					$values += $older;
				}
			}
		}

		return $values;
	}
}
