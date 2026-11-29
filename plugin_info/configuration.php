<?php
require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';
if (!isConnect('admin')) throw new Exception('Accès refusé');
?>
<div class="alert alert-info">Les identifiants Sector Alarm sont désormais configurés dans les paramètres de chaque centrale. Les identifiants globaux ne sont plus utilisés. Renseignez un email et un mot de passe pour chaque centrale. Par défaut, le PIN est demandé à chaque activation ou désactivation. Le mode « Sans saisie de PIN » permet de conserver un PIN chiffré côté serveur ; sa désactivation suivie d’une sauvegarde efface le PIN enregistré.</div>
