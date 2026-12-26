<?php
/** config/optionen.json: Katalog gültig, Standardwerte = Plugin-Standard, Export/Import-Rundreise, kein Geheimnis, Manipulation, Rollback. */
declare(strict_types=1);

define('ABSPATH', __DIR__);
function esc_attr($t) { return $t; }

$root = dirname(__DIR__) . '/mgd-notification-center/';
require $root . 'includes/class-mgd-notification-icons.php';
require $root . 'includes/class-mgd-notification-plugin.php';
spl_autoload_register(static function (string $c) use ($root): void {
    $p = 'Mgd\\NotificationCenter\\Kit\\';
    if (str_starts_with($c, $p)) {
        $f = $root . 'includes/Kit/' . str_replace('\\', '/', substr($c, strlen($p))) . '.php';
        if (is_file($f)) {
            require $f;
        }
    }
});
function check(bool $ok, string $name): void
{
    if (!$ok) {
        fwrite(STDERR, 'FAIL ' . $name . "\n");
        exit(1);
    }
}

use Mgd\NotificationCenter\Kit\Config\{Blocklist, ConfigFile, ConfigService, ConfigStore, OptionCatalog};

$cat = OptionCatalog::fromJson((string) file_get_contents($root . 'config/optionen.json'));
check($cat !== null, 'Katalog gültig');
check($cat->product === 'mgd-notification-center-wordpress', 'Produkt passt zu Setup::tools');
foreach ($cat->ids() as $id) {
    check(!Blocklist::id($id), 'Sperrliste: ' . $id);
}
// Standardwerte + Icons wie im Plugin (eine Wahrheit)
$defaults = MGD_Notification_Plugin::default_settings();
foreach ($cat->exportable() as $id) {
    check(array_key_exists($id, $defaults), 'Option bekannt: ' . $id);
    check($defaults[$id] === $cat->option($id)['default'], 'Standard gleich: ' . $id);
}
check($cat->option('icon')['enum'] === array_keys(MGD_Notification_Icons::choices()), 'Icons gleich');

final class Mem implements ConfigStore
{
    public array $v = [];
    public array $s = [];
    public function values(): array { return $this->v; }
    public function save(array $values): bool { $this->v = $values; return true; }
    public function snapshots(): array { return $this->s; }
    public function saveSnapshots(array $snapshots): bool { $this->s = $snapshots; return true; }
}
$clean = static fn (array $w): ?array => MGD_Notification_Plugin::import_clean($w);
$mine = ['placement' => 'menu', 'visible_limit' => 9, 'icon' => 'star'];
$secret = ['announce_post_types' => ['GEHEIM']];

// Export hier
$st = new Mem();
$st->v = array_merge($defaults, $mine, $secret);
$r = (new ConfigService($cat, $st, null, $clean))->export('wordpress', '2.5.10');
check($r['skipped'] === [], 'nix übersprungen');
check($r['file']['options'] === $mine, 'genau die drei Werte im Export');
$json = ConfigFile::toJson($r['file']);
check(!str_contains($json, 'GEHEIM') && !str_contains($json, '@'), 'kein Geheimnis in der Datei');

// Import auf frischem System
$st2 = new Mem();
$st2->v = $defaults;
$svc2 = new ConfigService($cat, $st2, null, $clean);
$p = $svc2->previewFile($json, 'wordpress');
check($p['ok'], 'Datei-Vorschau ok');
$f = ConfigFile::parse($json)['file'];
$a = $svc2->apply($f['options'], $p['revision'], array_column($p['changes'], 'id'));
check($a['ok'], 'Import ok');
foreach ($mine as $k => $v) {
    check($st2->v[$k] === $v, 'übernommen: ' . $k);
}
check($st2->v['announce_post_types'] === $defaults['announce_post_types'], 'fremde Option unangetastet');
// veränderte Datei + gesperrte Option + Quatsch Wert
check(!$svc2->previewFile(str_replace('"star"', '"info"', $json), 'wordpress')['ok'], 'veränderte Datei abgelehnt');
check(!$svc2->preview($secret, '')['ok'], 'Patch abgelehnt');
check(!$svc2->preview(['visible_limit' => 999], '')['ok'], 'zu großer Wert abgelehnt');
// Rollback
check($svc2->rollback($a['snapshot'])['ok'], 'Rollback');
foreach (array_keys($mine) as $k) {
    check($st2->v[$k] === $defaults[$k], 'zurück: ' . $k);
}
echo "ok\n";
