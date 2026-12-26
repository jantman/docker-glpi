<?php
/**
 * Smoke test for the Docker inventory patch, run inside the built image:
 *   docker run --rm -v "$PWD/tests:/tests:ro" --entrypoint php IMAGE /tests/docker_hack_test.php
 *
 * It converts a legacy FusionInventory XML inventory exactly as
 * Inventory::setData() does, runs the patched hook on the result, and checks
 * that the result still validates against the inventory schema. That is the
 * point where the patch runs in setData(), so a change in the converted shape
 * upstream fails here rather than quietly emptying the Docker report.
 */

require '/var/www/glpi/vendor/autoload.php';

use Glpi\Inventory\Converter;
use Glpi\Inventory\Inventory;

$failures = 0;
function check(bool $cond, string $msg): void
{
    global $failures;
    echo ($cond ? 'ok   ' : 'FAIL ') . $msg . "\n";
    if (!$cond) {
        $failures++;
    }
}

check(
    method_exists(Inventory::class, 'jantmanDockerHack'),
    'patched method present in Inventory'
);
$src = file_get_contents('/var/www/glpi/src/Glpi/Inventory/Inventory.php');
check(
    str_contains($src, '$data = $this->jantmanDockerHack($data);'),
    'setData() calls the patched method'
);

$converter = new Converter();
$data = json_decode($converter->convert(file_get_contents(__DIR__ . '/fixtures-docker-vm.xml')));

$inventory = (new ReflectionClass(Inventory::class))->newInstanceWithoutConstructor();
$data = $inventory->jantmanDockerHack($data);

$vms = [];
foreach ($data->content->virtualmachines as $vm) {
    $vms[$vm->name] = $vm;
}
check(($vms['app']->comment ?? null) === 'example/app:1.2.3', 'tagged docker VM comment is its image');
check(($vms['untagged']->comment ?? null) === 'example/untagged', 'untagged docker VM comment is its image');
check(!isset($vms['kvm-guest']->comment), 'non-docker VM comment untouched');

$docker_sw = array_values(array_filter(
    $data->content->softwares ?? [],
    fn($s) => ($s->publisher ?? null) === 'docker'
));
check(count($docker_sw) === 1, 'one docker software entry (tagged images only)');
check(
    ($docker_sw[0]->name ?? null) === 'example/app' && ($docker_sw[0]->version ?? null) === '1.2.3',
    'docker software has image name and tag'
);

try {
    $converter->getSchema()->validate($data);
    check(true, 'patched inventory validates against the schema');
} catch (Throwable $e) {
    check(false, 'patched inventory validates against the schema: ' . $e->getMessage());
}

exit($failures === 0 ? 0 : 1);
