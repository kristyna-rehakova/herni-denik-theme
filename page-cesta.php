<?php
/**
 * Template Name: Cesta (soukromý itinerář)
 * Program po dnech, tipy na výlety, ubytování a rezervace, mapa.
 * Přístup hlídá inc/trip.php – kdo sem nesmí, dostane 404 dřív, než se šablona načte.
 */
if (!defined('ABSPATH')) exit;
get_header();

if (!hd_trip_can_view()) {
    if (hd_trip_can_claim()): ?>
      <h1>✈️ Itinerář cesty</h1>
      <section class="card acc-card">
        <h2>Založit soukromý itinerář</h2>
        <p>Itinerář uvidí jen účet, který ho založí, a lidé, které si pak sám zaškrtne v nastavení. Ostatním se v deníku vůbec neukáže.</p>
        <p class="hd-hint">Po založení si v nastavení vyplníš název a data cesty.</p>
        <div class="hd-modal-actions" style="justify-content:flex-start">
          <a class="btn" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=hd_trip_claim'), 'hd_trip_claim')); ?>">Založit jako můj itinerář</a>
        </div>
      </section>
    <?php endif;
    get_footer();
    return;
}

$is_owner = hd_trip_is_owner();
$base     = hd_trip_url();
$items    = hd_trip_items();
$kinds    = hd_trip_kinds();
$statuses = hd_trip_statuses();
$today    = current_time('Y-m-d');

$msgs = [
    'ok'       => ['ok',  '✅ Uloženo.'],
    'del'      => ['ok',  '🗑️ Položka byla smazána.'],
    'saved'    => ['ok',  '✅ Nastavení uloženo.'],
    'claimed'  => ['ok',  '✅ Itinerář je založený. Vyplň název a data cesty.'],
    'imported' => ['ok',  '✅ Položky byly vloženy.'],
    'noimport' => ['err', 'Nic se nevložilo – zkontroluj, že každý řádek má na pátém místě název.'],
    'nocoords' => ['err', 'Uloženo, ale souřadnice se nepodařilo přečíst – položka nebude na mapě. Zadej je jako „50.0875, 14.4213" nebo vlož dlouhý odkaz z Google Map.'],
    'empty'    => ['err', 'Vyplň prosím název.'],
    'err'      => ['err', 'Položku se nepodařilo uložit.'],
];
$flash = sanitize_key($_GET['hd_trip'] ?? '');
if (isset($msgs[$flash])) echo '<div class="hd-flash ' . $msgs[$flash][0] . '">' . esc_html($msgs[$flash][1]) . '</div>';

/* ---- co je ve formuláři (nová položka / úprava) ---- */
$edit = null;
$edit_id = intval($_GET['edit'] ?? 0);
if ($edit_id) { foreach ($items as $it) { if ($it['id'] === $edit_id) { $edit = $it; break; } } }
$pre_date = sanitize_text_field(wp_unslash($_GET['den'] ?? ''));
if (!hd_trip_valid_date($pre_date)) $pre_date = '';
$pre_type = sanitize_key($_GET['typ'] ?? '');
if (!isset(hd_trip_types()[$pre_type])) $pre_type = 'plan';
$f = $edit ?: ['id' => 0, 'title' => '', 'type' => $pre_type, 'kind' => $pre_type === 'stay' ? 'hotel' : 'misto',
    'date' => $pre_date, 'time' => '', 'date_end' => '', 'time_end' => '', 'place' => '', 'url' => '',
    'note' => '', 'code' => '', 'status' => 'napad', 'lat' => '', 'lng' => ''];
$form_open = $edit || $pre_date || isset($_GET['typ']) || in_array($flash, ['empty', 'err'], true);

/* ---- program po dnech ---- */
$first = hd_trip_start(); $last = hd_trip_end();
$by_day = []; $nights = [];
foreach ($items as $it) {
    if ($it['date'] === '') continue;
    $by_day[$it['date']][] = ['t' => $it['time'], 'it' => $it, 'role' => 'main'];
    $first = min($first, $it['date']); $last = max($last, $it['date']);
    if ($it['date_end'] !== '' && $it['date_end'] > $it['date']) {
        $last = max($last, $it['date_end']);
        if ($it['type'] === 'stay') {
            $by_day[$it['date_end']][] = ['t' => $it['time_end'], 'it' => $it, 'role' => 'out'];
            $d = $it['date'];
            while ($d < $it['date_end']) { $nights[$d][] = $it; $d = gmdate('Y-m-d', strtotime($d . ' +1 day UTC')); }
        } else {
            $by_day[$it['date_end']][] = ['t' => $it['time_end'], 'it' => $it, 'role' => 'arr'];
        }
    }
}
$span = min(hd_trip_days_between($first, $last), 120); // pojistka proti překlepu v roce

$tips = array_values(array_filter($items, function ($i) { return $i['type'] === 'tip'; }));
$stays = array_values(array_filter($items, function ($i) { return $i['type'] === 'stay'; }));
hd_trip_sort($tips); hd_trip_sort($stays);
$on_map = count(array_filter($items, function ($i) { return $i['lat'] !== '' && $i['lng'] !== ''; }));

$to_start = hd_trip_days_between($today, hd_trip_start());
$to_end   = hd_trip_days_between($today, hd_trip_end());
if ($to_start > 0) {
    $count_big   = (string) $to_start;
    $count_small = ($to_start === 1 ? 'den' : ($to_start < 5 ? 'dny' : 'dní')) . ' do odjezdu';
} elseif ($to_end >= 0) {
    $count_big   = (string) (1 - $to_start);
    $count_small = 'den z ' . (hd_trip_days_between(hd_trip_start(), hd_trip_end()) + 1);
} else {
    $count_big   = '✓';
    $count_small = 'cesta proběhla';
}

/** Jedna položka (v programu, tipech i rezervacích). */
function hd_trip_render_item($it, $base, $role = 'main', $show_date = false) {
    $statuses = hd_trip_statuses();
    $t  = hd_trip_fmt_time($it['time']);
    $te = hd_trip_fmt_time($it['time_end']);
    $multi = $it['date_end'] !== '' && $it['date'] !== '' && $it['date_end'] > $it['date'];

    if ($role === 'arr')      { $when = $te; $prefix = $it['kind'] === 'let' ? 'Přílet: ' : 'Konec: '; }
    elseif ($role === 'out')  { $when = $te; $prefix = 'Odjezd: '; }
    else {
        $prefix = '';
        if ($multi && $show_date) {
            // seznam rezervací / tipů: celé rozmezí
            $when = hd_trip_fmt_date($it['date']) . ' – ' . hd_trip_fmt_date($it['date_end']);
        } else {
            if ($multi && $it['type'] === 'stay') $when = $t; // v programu jen příjezd, odjezd má vlastní řádek
            elseif ($multi)       $when = trim($t . ' → ' . $te) . ' (+' . hd_trip_days_between($it['date'], $it['date_end']) . ' d)';
            elseif ($t && $te)    $when = $t . '–' . $te;
            else                  $when = $t;
            if ($show_date && $it['date'] !== '') $when = trim(hd_trip_fmt_date($it['date']) . ' ' . $when);
        }
    }
    $sub = $role !== 'main';
    ?>
    <div class="trip-item <?php echo $sub ? 'is-sub' : ''; ?> <?php echo ($it['type'] === 'tip' && $it['status'] === 'hotovo') ? 'is-done' : ''; ?>">
      <div class="trip-time"><?php echo esc_html($when); ?></div>
      <div class="trip-ico"><?php echo esc_html(hd_trip_icon($it)); ?></div>
      <div class="trip-body">
        <div class="trip-title">
          <?php echo esc_html($prefix); ?>
          <?php if ($it['url'] && !$sub): ?>
            <a href="<?php echo esc_url($it['url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($it['title']); ?></a>
          <?php else: echo esc_html($it['title']); endif; ?>
          <?php if ($it['type'] === 'tip' && !$sub): $s = $statuses[$it['status']]; ?>
            <a class="trip-badge st-<?php echo esc_attr($it['status']); ?>" title="Kliknutím přepneš stav" href="<?php echo esc_url(hd_trip_action_url('hd_trip_status', $it['id'])); ?>"><?php echo esc_html($s[0] . ' ' . $s[1]); ?></a>
          <?php endif; ?>
        </div>
        <?php if (!$sub): ?>
          <?php if ($it['place']): ?><div class="trip-meta">📍 <?php echo esc_html($it['place']); ?></div><?php endif; ?>
          <?php if ($it['code']): ?><div class="trip-meta">🔖 Rezervace: <strong><?php echo esc_html($it['code']); ?></strong></div><?php endif; ?>
          <?php if ($it['note']): ?><div class="trip-note"><?php echo nl2br(esc_html($it['note'])); ?></div><?php endif; ?>
        <?php endif; ?>
      </div>
      <?php if (!$sub): ?>
        <div class="trip-tools">
          <a href="<?php echo esc_url(add_query_arg('edit', $it['id'], $base) . '#pridat'); ?>" title="Upravit">✏️</a>
          <a href="<?php echo esc_url(hd_trip_action_url('hd_trip_delete', $it['id'])); ?>" title="Smazat" onclick="return confirm('Opravdu smazat?')">🗑️</a>
        </div>
      <?php endif; ?>
    </div>
    <?php
}
?>

<div class="trip-head">
  <div class="trip-head-main">
    <div class="trip-kicker">✈️ Itinerář · 🔒 soukromé</div>
    <h1><?php echo esc_html(hd_trip_name()); ?></h1>
    <div class="trip-sub"><?php echo esc_html(hd_trip_fmt_date(hd_trip_start(), true) . ' – ' . hd_trip_fmt_date(hd_trip_end(), true)); ?></div>
  </div>
  <div class="trip-countdown">
    <strong><?php echo esc_html($count_big); ?></strong>
    <span><?php echo esc_html($count_small); ?></span>
  </div>
</div>

<nav class="trip-tabs" id="trip-tabs">
  <a href="#program" data-tab="program">🗓️ Program</a>
  <a href="#tipy" data-tab="tipy">💡 Tipy <span class="trip-count"><?php echo count($tips); ?></span></a>
  <a href="#ubytovani" data-tab="ubytovani">🏨 Ubytování a rezervace <span class="trip-count"><?php echo count($stays); ?></span></a>
  <a href="#mapa" data-tab="mapa">🗺️ Mapa <span class="trip-count"><?php echo (int) $on_map; ?></span></a>
  <?php if ($is_owner): ?><a href="#nastaveni" data-tab="nastaveni">⚙️ Nastavení</a><?php endif; ?>
</nav>

<!-- ============ přidat / upravit ============ -->
<details class="card acc-card trip-form" id="pridat" <?php echo $form_open ? 'open' : ''; ?>>
  <summary><?php echo $edit ? '✏️ Upravit: ' . esc_html($edit['title']) : '➕ Přidat položku'; ?></summary>
  <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="acc-form">
    <input type="hidden" name="action" value="hd_trip_save">
    <input type="hidden" name="id" value="<?php echo (int) $f['id']; ?>">
    <?php wp_nonce_field('hd_trip_save', 'hd_trip_nonce'); ?>

    <div class="trip-grid">
      <label class="hd-fld">Kam to patří
        <select name="type" id="trip-type">
          <?php foreach (hd_trip_types() as $k => $label): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($f['type'], $k); ?>><?php echo esc_html($label); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="hd-fld">Druh
        <select name="kind">
          <?php foreach ($kinds as $k => $kd): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($f['kind'], $k); ?>><?php echo esc_html($kd[0] . ' ' . $kd[1]); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <label class="hd-fld">Název<input type="text" name="title" required maxlength="160" value="<?php echo esc_attr($f['title']); ?>" placeholder="Např. památka, hotel, vlak…"></label>

    <div class="trip-grid four">
      <label class="hd-fld">Datum <span class="hd-hint" data-only="tip">(nepovinné)</span><input type="date" name="date" value="<?php echo esc_attr($f['date']); ?>"></label>
      <label class="hd-fld">Čas<input type="time" name="time" value="<?php echo esc_attr($f['time']); ?>"></label>
      <label class="hd-fld">Do data <span class="hd-hint">(přílet, odjezd z hotelu)</span><input type="date" name="date_end" value="<?php echo esc_attr($f['date_end']); ?>"></label>
      <label class="hd-fld">Do času<input type="time" name="time_end" value="<?php echo esc_attr($f['time_end']); ?>"></label>
    </div>

    <div class="trip-grid">
      <label class="hd-fld">Místo / adresa<input type="text" name="place" id="trip-place" maxlength="200" value="<?php echo esc_attr($f['place']); ?>"></label>
      <label class="hd-fld">Odkaz<input type="url" name="url" value="<?php echo esc_attr($f['url']); ?>" placeholder="https://…"></label>
    </div>

    <div class="trip-grid">
      <label class="hd-fld">Na mapu <span class="hd-hint">(souřadnice nebo dlouhý odkaz z Google Map)</span>
        <span class="trip-coords">
          <input type="text" name="coords" id="trip-coords" value="<?php echo esc_attr(($f['lat'] !== '' && $f['lng'] !== '') ? $f['lat'] . ', ' . $f['lng'] : ''); ?>" placeholder="50.0875, 14.4213">
          <button type="button" class="btn small secondary" id="trip-geocode" title="Vyhledá souřadnice podle pole Místo (nebo Název)">📍 Najít</button>
        </span>
        <span class="hd-hint" id="trip-geocode-msg"></span>
      </label>
      <label class="hd-fld" data-only="tip">Stav tipu
        <select name="status">
          <?php foreach ($statuses as $k => $s): ?>
            <option value="<?php echo esc_attr($k); ?>" <?php selected($f['status'], $k); ?>><?php echo esc_html($s[0] . ' ' . $s[1]); ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <label class="hd-fld" data-hide="tip">Číslo rezervace<input type="text" name="code" maxlength="80" value="<?php echo esc_attr($f['code']); ?>"></label>
    </div>

    <label class="hd-fld">Poznámka<textarea name="note" rows="3"><?php echo esc_textarea($f['note']); ?></textarea></label>

    <div class="hd-modal-actions">
      <?php if ($edit || $form_open): ?><a class="btn back" href="<?php echo esc_url($base); ?>">Zrušit</a><?php endif; ?>
      <button type="submit" class="btn"><?php echo $edit ? 'Uložit změny' : 'Přidat'; ?></button>
    </div>
  </form>
</details>

<!-- ============ program ============ -->
<section class="trip-pane" id="program" data-pane="program">
  <?php for ($i = 0; $i <= $span; $i++):
      $day = gmdate('Y-m-d', strtotime($first . ' +' . $i . ' day UTC'));
      $entries = $by_day[$day] ?? [];
      usort($entries, function ($a, $b) { return strcmp($a['t'] ?: '99:99', $b['t'] ?: '99:99'); });
      $in_trip = $day >= hd_trip_start() && $day <= hd_trip_end();
      $n = hd_trip_days_between(hd_trip_start(), $day) + 1;
  ?>
    <div class="trip-day card <?php echo $day === $today ? 'is-today' : ''; ?> <?php echo $entries ? '' : 'is-empty'; ?>" id="den-<?php echo esc_attr($day); ?>">
      <div class="trip-day-head">
        <h2><?php echo esc_html(hd_trip_fmt_date($day)); ?></h2>
        <?php if ($in_trip): ?><span class="trip-daynum">Den <?php echo (int) $n; ?></span><?php endif; ?>
        <?php if ($day === $today): ?><span class="trip-badge st-plan">dnes</span><?php endif; ?>
        <span class="spacer"></span>
        <a class="trip-add-link" href="<?php echo esc_url(add_query_arg('den', $day, $base) . '#pridat'); ?>">＋ přidat</a>
      </div>
      <?php foreach (($nights[$day] ?? []) as $st): ?>
        <div class="trip-night">🌙 Nocleh: <?php echo esc_html($st['title']); ?><?php echo $st['place'] ? ' · ' . esc_html($st['place']) : ''; ?></div>
      <?php endforeach; ?>
      <?php foreach ($entries as $e) hd_trip_render_item($e['it'], $base, $e['role']); ?>
      <?php if (!$entries): ?><div class="trip-free">Zatím volno.</div><?php endif; ?>
    </div>
  <?php endfor; ?>
</section>

<!-- ============ tipy ============ -->
<section class="trip-pane" id="tipy" data-pane="tipy">
  <p class="hd-hint">Zásobník nápadů. Když tipu doplníš datum, objeví se i v programu toho dne. Kliknutím na štítek přepneš stav.
    <a href="<?php echo esc_url(add_query_arg('typ', 'tip', $base) . '#pridat'); ?>">＋ přidat tip</a></p>
  <?php if (!$tips): ?>
    <div class="empty card" style="padding:40px 20px">Zatím žádné tipy.</div>
  <?php else: foreach ($statuses as $sk => $s):
      $group = array_values(array_filter($tips, function ($t) use ($sk) { return $t['status'] === $sk; }));
      if (!$group) continue; ?>
    <h2 class="todo-sec"><?php echo esc_html($s[0] . ' ' . $s[1]); ?> (<?php echo count($group); ?>)</h2>
    <div class="card trip-list"><?php foreach ($group as $t) hd_trip_render_item($t, $base, 'main', true); ?></div>
  <?php endforeach; endif; ?>
</section>

<!-- ============ ubytování a rezervace ============ -->
<section class="trip-pane" id="ubytovani" data-pane="ubytovani">
  <p class="hd-hint">Hotely, vlaky, vstupenky – vše s číslem rezervace na jednom místě.
    <a href="<?php echo esc_url(add_query_arg('typ', 'stay', $base) . '#pridat'); ?>">＋ přidat rezervaci</a></p>
  <?php if (!$stays): ?>
    <div class="empty card" style="padding:40px 20px">Zatím žádné ubytování ani rezervace.</div>
  <?php else: ?>
    <div class="card trip-list">
      <?php foreach ($stays as $st):
          hd_trip_render_item($st, $base, 'main', true);
          if ($st['date'] !== '' && $st['date_end'] > $st['date']):
              $nn = hd_trip_days_between($st['date'], $st['date_end']); ?>
            <div class="trip-nights-count">🌙 <?php echo (int) $nn; ?> <?php echo $nn === 1 ? 'noc' : ($nn < 5 ? 'noci' : 'nocí'); ?></div>
      <?php endif; endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- ============ mapa ============ -->
<section class="trip-pane" id="mapa" data-pane="mapa">
  <p class="hd-hint">Na mapě jsou položky, které mají vyplněné pole „Na mapu". Lety ukazují cílové letiště.</p>
  <div class="trip-map-legend">
    <label><input type="checkbox" data-layer="plan" checked> 🗓️ Program</label>
    <label><input type="checkbox" data-layer="tip" checked> 💡 Tipy</label>
    <label><input type="checkbox" data-layer="stay" checked> 🏨 Ubytování a rezervace</label>
  </div>
  <div id="trip-map" class="card"></div>
  <noscript><p>Mapa potřebuje zapnutý JavaScript.</p></noscript>
</section>

<!-- ============ nastavení (jen majitel) ============ -->
<?php if ($is_owner): ?>
<section class="trip-pane" id="nastaveni" data-pane="nastaveni">
  <div class="card acc-card">
    <h2>⚙️ Nastavení cesty</h2>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="acc-form">
      <input type="hidden" name="action" value="hd_trip_settings">
      <?php wp_nonce_field('hd_trip_settings', 'hd_trip_nonce'); ?>
      <label class="hd-fld">Název cesty<input type="text" name="name" maxlength="80" value="<?php echo esc_attr(hd_trip_name()); ?>"></label>
      <div class="trip-grid">
        <label class="hd-fld">Od<input type="date" name="start" value="<?php echo esc_attr(hd_trip_start()); ?>"></label>
        <label class="hd-fld">Do<input type="date" name="end" value="<?php echo esc_attr(hd_trip_end()); ?>"></label>
      </div>

      <fieldset class="hd-fld trip-users">
        <legend>Kdo itinerář vidí kromě tebe</legend>
        <span class="hd-hint">Zaškrtnutí lidé ho uvidí a můžou do něj přidávat a upravovat. Nikdo jiný se o něm v deníku nedozví.</span>
        <?php
        $allowed = hd_trip_allowed_ids();
        $users = get_users(['exclude' => [hd_trip_owner_id()], 'orderby' => 'display_name', 'fields' => ['ID', 'display_name']]);
        if (!$users) echo '<span class="hd-hint">V deníku zatím nejsou žádné další účty.</span>';
        foreach ($users as $u): ?>
          <label class="trip-user"><input type="checkbox" name="users[]" value="<?php echo (int) $u->ID; ?>" <?php checked(in_array((int) $u->ID, $allowed, true)); ?>> <?php echo esc_html($u->display_name); ?></label>
        <?php endforeach; ?>
      </fieldset>

      <div class="hd-modal-actions"><button type="submit" class="btn">Uložit nastavení</button></div>
    </form>
  </div>

  <div class="card acc-card" style="margin-top:16px">
    <h2>📋 Hromadné vložení</h2>
    <p class="hd-hint">Jeden řádek = jedna položka, pole odděluj středníkem:<br><code>datum; čas; datum do; čas do; název; místo</code><br>Datum piš jako 1. 5. 2030 nebo 2030-05-01. Co nevíš, nech prázdné.</p>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="acc-form">
      <input type="hidden" name="action" value="hd_trip_import">
      <?php wp_nonce_field('hd_trip_import', 'hd_trip_nonce'); ?>
      <div class="trip-grid">
        <label class="hd-fld">Kam to patří
          <select name="type"><?php foreach (hd_trip_types() as $k => $label): ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($label); ?></option><?php endforeach; ?></select>
        </label>
        <label class="hd-fld">Druh
          <select name="kind"><?php foreach ($kinds as $k => $kd): ?><option value="<?php echo esc_attr($k); ?>"><?php echo esc_html($kd[0] . ' ' . $kd[1]); ?></option><?php endforeach; ?></select>
        </label>
      </div>
      <label class="hd-fld">Řádky<textarea name="rows" rows="8" required placeholder="1. 5. 2030; 9:55; ; 11:00; Název; Místo"></textarea></label>
      <div class="hd-modal-actions"><button type="submit" class="btn">Vložit</button></div>
    </form>
  </div>
</section>
<?php endif; ?>

<?php get_footer(); ?>
