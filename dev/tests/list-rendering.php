<?php
/** php dev/tests/list-rendering.php /usr/share/zabbix (native HTML classes, no database). */
$ui = $argv[1] ?? '/usr/share/zabbix';
function _s($text, ...$args) { return sprintf($text, ...$args); }
function _x($text, $context) { return $text; }
function _n($one, $many, $count) { return $count === 1 ? $one : $many; }
function zbx_formatDomId($value) { return str_replace(["[", "]"], ["_", ""], $value); }
require $ui.'/include/defines.inc.php';
require $ui.'/include/translateDefines.inc.php';
require $ui.'/include/classes/core/CAutoloader.php';
$loader = new CAutoloader();
$paths = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($ui.'/include/classes', FilesystemIterator::SKIP_DOTS),
	RecursiveIteratorIterator::SELF_FIRST) as $entry) {
	if ($entry->isDir()) { $paths[] = $entry->getPathname(); }
}
$loader->addNamespace('', $paths);
$loader->addNamespace('Modules\\VMwareMonitoring', [dirname(__DIR__, 2)]);
$loader->register();
CView::registerDirectory(dirname(__DIR__, 2).'/views');
use Modules\VMwareMonitoring\Includes\VMwareCollector;
use Modules\VMwareMonitoring\Includes\VMwareItemMenu;
use Modules\VMwareMonitoring\Includes\VMwareTabRenderer;
function check($condition, $message) { if (!$condition) { throw new RuntimeException($message); } }
$_GET = ['action' => 'vmware.monitoring.list.data', 'filter_hostids' => ['42'], 'filter_groupids' => ['7'],
	'tab' => 'vcenters', 'page' => '2', 'force_vcenter_refresh' => '1'];
$html = (string) VMwareItemMenu::link('value', '100');
preg_match('/data-menu-popup="([^"]+)"/', $html, $match);
$menu = json_decode(html_entity_decode($match[1], ENT_QUOTES), true, 512, JSON_THROW_ON_ERROR);
parse_str(parse_url($menu['data']['backurl'], PHP_URL_QUERY), $args);
check($args['action'] === 'vmware.monitoring.list', 'Native item actions return to the normal page');
check($args['filter_hostids'] === ['42'] && $args['filter_groupids'] === ['7'] && $args['filter_set'] === '1',
	'Item menus preserve the original filter scope');
check($args['page'] === '2' && !isset($args['force_vcenter_refresh']), 'Back links retain pagination without repeating cache invalidation');
$summary = (new CView('vmware.monitoring.list.summary', ['totals' => [
	'vcenters' => 17, 'hypervisors' => 250, 'vms' => 2133, 'datastores' => 12
]]))->getOutput();
check(str_contains($summary, '>250<') && !str_contains($summary, '<script'), 'Summary fragments contain metrics without page scripts');
$data = ['tab' => 'vcenters', 'vcenters' => [[
	'hostid' => '42', 'name' => '<script>vCenter</script>', 'location_path' => [],
	'metrics' => ['health' => 0, 'health_itemid' => '100', 'version' => '8', 'version_itemid' => '101',
		'fullname' => 'VMware vCenter Server 8.0.3 build-24322831', 'fullname_itemid' => '102'],
	'problems' => [], 'problem_hostids' => ['42'], 'hypervisors' => 250, 'vms' => 2133,
	'datastores' => 12, 'inventory' => ['notes' => '<script>notes</script>']
]], 'location_groups' => [], 'paging' => null];
$content = (new CView('vmware.monitoring.list.content', $data))->getOutput();
check(str_contains($content, 'vmware-monitoring-vcenters-table'), 'JSON content retains the native inventory table');
check(!str_contains($content, '<script') && str_contains($content, '&lt;script&gt;notes'), 'Fragments escape inventory text and contain no executable scripts');
check(substr_count($content, 'data-menu-popup=') === 3, 'Health, version and build keep their native item actions');
foreach (['vcenter', 'health', 'problems', 'version', 'build', 'hypervisors', 'vms', 'datastores', 'notes'] as $field) {
	check(str_contains($content, 'sort='.$field.'&amp;sortorder='), "The $field header has an asynchronous sort link");
}
check(str_contains($content, '>24322831<'), 'The vCenter list shows the build number from the full product name');
$hypervisor = ['hostid' => '50', 'name' => 'esx1', 'problems' => [], 'metrics' => array_fill_keys(
	array_values(VMwareCollector::HYPERVISOR_KEYS), null)];
$hypervisor['metrics'] = ['version' => '8.0.3', 'fullname' => 'VMware ESXi 8.0.3 build-24280767',
	'fullname_itemid' => '103'] + $hypervisor['metrics'];
$unknown = ['hostid' => '51', 'name' => 'esx2'] + $hypervisor;
$unknown['metrics'] = ['fullname' => null] + $unknown['metrics'];
$hypervisors = VMwareTabRenderer::render('hypervisors', ['rows' => [$hypervisor, $unknown], 'page' => 1, 'pages' => 1,
	'total' => 2, 'per_page' => 50]);
check(str_contains($hypervisors, '>24280767<') && str_contains($hypervisors, 'data-vmware-monitoring-sort="build"'),
	'The hypervisor list shows a sortable build number');
check(preg_match_all('/<th[ >]/', $hypervisors) === 11 && preg_match_all('/<td[ >]/', $hypervisors) === 22,
	'Every hypervisor row fills all eleven columns');
$hypervisor += ['vcenter' => '<b>vc</b>', 'vcenter_hostid' => '42'];
$all = (new CView('vmware.monitoring.list.content', ['tab' => 'hypervisors', 'hypervisors' => [
	'rows' => [$hypervisor], 'page' => 2, 'pages' => 3, 'total' => 120, 'per_page' => 50, 'search' => 'esx',
	'sort' => 'build', 'sortorder' => ZBX_SORT_UP,
	'url' => (new CUrl('zabbix.php'))->setArgument('action', 'vmware.monitoring.list')->setArgument('tab', 'hypervisors')
		->setArgument('search', 'esx')->setArgument('sort', 'build')->setArgument('sortorder', ZBX_SORT_UP)
]]))->getOutput();
check(preg_match_all('/<th[ >]/', $all) === 12 && preg_match_all('/<td[ >]/', $all) === 12,
	'The combined list adds a vCenter column');
check(str_contains($all, '&lt;b&gt;vc&lt;/b&gt;') && !str_contains($all, '<b>vc'), 'vCenter names are escaped');
check(str_contains($all, 'search=esx&amp;sort=build&amp;sortorder=DESC') && str_contains($all, 'page=3')
	&& !str_contains($all, 'data-vmware-monitoring-page'), 'Sort and page links keep the tab and search in the URL');
$data['sort'] = 'hypervisors'; $data['sortorder'] = ZBX_SORT_DOWN;
$content = (new CView('vmware.monitoring.list.content', $data))->getOutput();
check(str_contains($content, 'arrow-down') && str_contains($content, 'sort=hypervisors&amp;sortorder=ASC'),
	'Descending headers indicate the selected direction and toggle back to ascending');
$data['vcenters'] = [];
check(str_contains((new CView('vmware.monitoring.list.content', $data))->getOutput(), 'No vCenter hosts found'), 'Empty scopes render the empty inventory');
echo "List fragments, escaping and native item-menu return paths passed.\n";
