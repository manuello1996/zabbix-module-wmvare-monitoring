<?php declare(strict_types = 0); ?>
<script>
/** Batched, cached CPU history for every page that lists hypervisors or virtual machines. */
window.VMwareSparklines = class {
	constructor(cacheTtl = 10 * 60 * 1000) {
		this.cache = new Map();
		this.cacheTtl = cacheTtl;
	}

	clear() {
		this.cache.clear();
	}

	async load(root) {
		const targets = [...root.querySelectorAll('[data-vmware-monitoring-spark-itemid]')];
		const uncached = [];
		targets.forEach(target => {
			const itemid = target.dataset.vmwareMonitoringSparkItemid;
			const cached = this.cache.get(itemid);
			if (cached && cached.createdAt + this.cacheTtl > Date.now()) {
				this.draw(target, cached.history);
			}
			else {
				this.cache.delete(itemid);
				uncached.push(target);
			}
		});

		for (let offset = 0; offset < uncached.length; offset += 40) {
			const batch = uncached.slice(offset, offset + 40);
			const itemids = [...new Set(batch.map(target => target.dataset.vmwareMonitoringSparkItemid))];
			const url = new Curl('zabbix.php');
			url.setArgument('action', 'vmware.monitoring.sparkline');
			url.setArgument('itemids', itemids);

			try {
				const response = await fetch(url.getUrl(), {cache: 'no-store'});
				const payload = await response.json();
				const histories = payload.history || {};
				itemids.forEach(itemid => this.cache.set(itemid, {
					history: histories[itemid] || [], createdAt: Date.now()
				}));
				batch.forEach(target => {
					this.draw(target, histories[target.dataset.vmwareMonitoringSparkItemid] || []);
				});
			}
			catch (error) {
				batch.forEach(target => target.setAttribute('aria-label',
					<?= json_encode(_('History unavailable')) ?>));
			}
		}
	}

	draw(target, points) {
		window.VMwareCommon.Sparkline.draw(target, points, {
			emptyLabel: <?= json_encode(_('No CPU history data')) ?>,
			labels: {min: <?= json_encode(_('Minimum')) ?>, current: <?= json_encode(_('Current')) ?>,
				max: <?= json_encode(_('Maximum')) ?>}
		});
	}
};
</script>
