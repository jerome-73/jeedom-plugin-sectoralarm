<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
if (!isConnect('admin')) throw new Exception(translate::exec('{{Accès refusé}}','plugins/sectoralarm/plugin_info/configuration.php'));
$manifest = json_decode(file_get_contents(__DIR__ . '/info.json'), true);
$version = $manifest['version'] ?? '';
?>
<?php if (is_string($version) && $version !== '') { ?>
<p><strong>{{Version du plugin}}</strong> : <?= htmlspecialchars($version, ENT_QUOTES, 'UTF-8') ?></p>
<?php } ?>
<div class="alert alert-info"><?= htmlspecialchars(translate::exec('{{Les identifiants Sector Alarm sont désormais configurés dans les paramètres de chaque centrale. Les identifiants globaux ne sont plus utilisés. Renseignez un email et un mot de passe pour chaque centrale. Par défaut, le PIN est demandé à chaque activation ou désactivation. Le mode « Sans saisie de PIN » permet de conserver un PIN chiffré côté serveur ; sa désactivation suivie d’une sauvegarde efface le PIN enregistré.}}','plugins/sectoralarm/plugin_info/configuration.php'), ENT_QUOTES, 'UTF-8') ?></div>
