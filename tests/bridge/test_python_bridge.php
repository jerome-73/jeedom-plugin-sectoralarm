<?php
class eqLogic {
    public static function byId($id) { return new self(); }
    public function getId() { return 100; }
    public function getConfiguration($key, $default = '') {
        return [
            'sector_email' => 'test@example.invalid',
            'sector_password' => 'fixture',
            'panel_id' => 'B',
            'sector_kind' => getenv('SA_BRIDGE_CASE') === 'camera_diagnostic' ? 'device' : 'panel',
            'device_type' => 'camera',
            'parent_panel' => 100,
            'serial_no' => 'CAM-B',
        ][$key] ?? $default;
    }
    public function checkAndUpdateCmd($id, $value) {}
}
class cmd {}
class log {
    public static function add(...$args) {}
}

require $argv[1];
$bridge = new ReflectionMethod(sectoralarm::class, 'callSectorRaw');
$process = new ReflectionMethod(sectoralarm::class, 'runPythonClient');
$panel = new sectoralarm();

function check($condition, $case) {
    if (!$condition) throw new RuntimeException($case);
    echo "OK $case\n";
}

function expectError($callback, $message, $code = 0) {
    try {
        $callback();
    } catch (Exception $error) {
        if ($error->getMessage() === $message && $error->getCode() === $code) return;
        throw $error;
    }
    throw new RuntimeException('Échec attendu : '.$message);
}

putenv('SA_BRIDGE_CASE=stderr');
$result = $bridge->invoke($panel, 'status');
check($result['ok'] && $result['panel_id'] === 'B', 'BR-01 stderr volumineux avant stdout');

putenv('SA_BRIDGE_CASE=exit');
expectError(function () use ($bridge,$panel) { $bridge->invoke($panel, 'status'); },
    'Échec du client Python (code 7)');
check(true, 'BR-02 JSON de succès avec code non nul refusé');

putenv('SA_BRIDGE_CASE=oversized');
expectError(function () use ($bridge,$panel) { $bridge->invoke($panel, 'status'); },
    'Réponse Python trop volumineuse');
check(true, 'BR-03 limite de sortie respectée');

putenv('SA_BRIDGE_CASE=invalid');
expectError(function () use ($bridge,$panel) { $bridge->invoke($panel, 'status'); },
    'Réponse Python invalide');
check(true, 'BR-04 JSON incomplet refusé');

putenv('SA_BRIDGE_CASE=timeout');
$start=hrtime(true);
expectError(function () use ($process,$argv) { $process->invoke(null,$argv[2],'{}',1024,0.2); },
    'Délai du client Python dépassé',125);
check((hrtime(true)-$start)<2000000000, 'BR-05 enfant muet arrêté au délai prévu');

putenv('SA_BRIDGE_CASE=closed');
expectError(function () use ($process,$argv) { $process->invoke(null,$argv[2],'{}',1024,0.2); },
    'Délai du client Python dépassé',125);
check(true, 'BR-06 délai appliqué après fermeture des sorties');

putenv('SA_BRIDGE_CASE=nominal');
$result = $bridge->invoke($panel, 'status');
check($result['ok'] && $result['state'] === 'partielle', 'BR-07 échange JSON nominal');

putenv('SA_BRIDGE_CASE=camera_diagnostic');
putenv('SECTOR_CAMERA_DEADLINE='.(time()+5));
expectError(function () use ($bridge,$panel) { $bridge->invoke($panel, 'camera_image'); },
    'Délai photo fictif',125);
check(true, 'BR-08 diagnostic du délai photo conservé');
