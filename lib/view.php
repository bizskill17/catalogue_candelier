<?php
// Page frame and picture grid.
declare(strict_types=1);
/** Company Master: [name, logo address or '']. */
function firm(): array
{
    $co = company(); $v = $co['has_logo'] ? (int)@filemtime(DATA_DIR . '/logo.png') : 0;
    return [$co['name'] !== '' ? $co['name'] : 'Chandelier Catalogue', $v ? 'image.php?logo&amp;v=' . $v : ''];
}
function top(string $title, string $page = ''): void
{
    $me = $page === '' ? null : me();
    $v = (string)@filemtime(__DIR__ . '/../assets/style.css');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' - Chandelier Catalogue</title><link rel="icon" href="assets/icon.svg"><link rel="stylesheet" href="assets/style.css?' . $v . '"></head><body' . ($me ? '' : ' class="plain"') . '>';
    if ($me) {
        $n = pendingCount();
        $items = ['pending' => 'Pending', 'categories' => 'Category Wise'] + (admin() ? ['category-master' => 'Category Master', 'users' => 'User Master', 'company' => 'Company Master', 'settings' => 'Settings'] : []);
        [$firm, $logo] = firm();
        $signs = ['pending' => 'clock', 'categories' => 'grid', 'category-master' => 'tag', 'users' => 'users', 'company' => 'shop', 'settings' => 'gear'];
        $count = fn(string $k) => $k === 'pending' && $n ? ' <b>' . $n . '</b>' : '';
        echo '<header><button type="button" class="burger" aria-label="Menu" aria-expanded="false" aria-controls="side">' . icon('menu') . '</button><a class="brand" title="' . e($firm) . '" href="' . e(url('pending')) . '">' . ($logo ? '<img class="firm" src="' . $logo . '" alt="">' : '<img src="assets/icon.svg" alt="" width="28" height="28">') . '<span>' . e($firm) . '</span></a><div id="side"><div class="sidetop"><strong>' . e($firm) . '</strong><button type="button" class="shut" aria-label="Close the menu">' . icon('close') . '</button></div><nav>';
        foreach ($items as $k => $label) echo '<a href="' . e(url($k)) . '"' . ($k === $page ? ' aria-current="page"' : '') . '>' . icon($signs[$k]) . '<span>' . $label . '</span>' . $count($k) . '</a>';
        echo '</nav><form method="post" action="' . e(url('logout')) . '">' . token() . '<span>' . e($me['name']) . '</span><button class="quiet">Log out</button></form></div></header>';
    }
    echo '<main>';
    if (isset($_SESSION['flash'])) { [$t, $bad] = $_SESSION['flash']; unset($_SESSION['flash']); echo '<p class="flash' . ($bad ? ' bad" role="alert' : '" role="status') . '">' . e($t) . '</p>'; }
}
function bottom(): void { echo '</main><script src="assets/app.js?' . (string)@filemtime(__DIR__ . '/../assets/app.js') . '"></script></body></html>'; }
/** Tick boxes for one or more categories. */
function categoryTicks(array $cats): string
{
    $o = '';
    foreach ($cats as $c) $o .= '<label><input type="checkbox" name="categories[]" value="' . $c['id'] . '"> <span>' . e($c['name']) . '</span></label>';
    return '<div class="ticks">' . $o . '<p class="none" hidden>No category found.</p></div><input type="search" placeholder="Search category" aria-label="Search category" autocomplete="off">';
}
function icon(string $name): string
{
    $d = ['close' => 'M6 6l12 12M18 6L6 18', 'menu' => 'M4 6h16M4 12h16M4 18h16', 'clock' => 'M12 7v5l3 2M21 12a9 9 0 1 1-18 0a9 9 0 1 1 18 0', 'grid' => 'M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z', 'tag' => 'M4 4h8l8 8l-8 8l-8-8zM8.500 8.500h.01',
        'users' => 'M12.500 8a3.500 3.500 0 1 1-7 0a3.500 3.500 0 1 1 7 0M3 20c0-4 2.500-6 6-6s6 2 6 6M16 5a3.500 3.500 0 0 1 0 6.500M18 14.500c2 .8 3 2.700 3 5.500', 'shop' => 'M4 10v10h16V10M3 10l2-6h14l2 6zM10 20v-6h4v6', 'gear' => 'M4 7h9M17 7h3M4 17h3M11 17h9M17 7a2 2 0 1 1-4 0a2 2 0 1 1 4 0M11 17a2 2 0 1 1-4 0a2 2 0 1 1 4 0',
        'back' => 'M20 12H5M11 6l-6 6 6 6', 'download' => 'M12 4v11M7 11l5 5 5-5M5 20h14', 'share' => 'M21 5a3 3 0 1 1-6 0a3 3 0 1 1 6 0M9 12a3 3 0 1 1-6 0a3 3 0 1 1 6 0M21 19a3 3 0 1 1-6 0a3 3 0 1 1 6 0M8.6 13.500l6.8 4M15.4 6.500l-6.8 4',
        'delete' => 'M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5M14 11v5', 'save' => 'M5 13l4.500 4.500L19 7', 'edit' => 'M4 20l1-5L16 4l4 4L9 19zM13.500 6.500l4 4', 'open' => 'M2 12c2.500-4.500 6-7 10-7s7.500 2.500 10 7c-2.500 4.500-6 7-10 7s-7.500-2.500-10-7zM15 12a3 3 0 1 1-6 0a3 3 0 1 1 6 0'][$name];
    return '<svg width="21" height="21" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . $d . '"/></svg>';
}
function pager(int $total, int $at, callable $link, int $size): void
{
    $pages = (int)ceil($total / $size);
    if ($pages < 2) return;
    echo '<nav class="pager" aria-label="Pages">';
    if ($at > 1) echo '<a href="' . e($link($at - 1)) . '" rel="prev">Previous</a>';
    for ($i = 1, $last = 0; $i <= $pages; $i++) {
        if ($i > 1 && $i < $pages && abs($i - $at) > 1) continue;      // first, last and the ones around this page
        if ($i > $last + 1) echo '<span>...</span>';
        echo '<a href="' . e($link($i)) . '"' . ($i === $at ? ' aria-current="page"' : '') . '>' . $i . '</a>'; $last = $i;
    }
    if ($at < $pages) echo '<a href="' . e($link($at + 1)) . '" rel="next">Next</a>';
    echo '</nav>';
}
/** One page of pictures: [rows, total, page number]. */
function pictures(string $where, array $args, int $size): array
{
    $total = (int)q('SELECT COUNT(*) FROM ' . PICTURES . " WHERE deleted_at IS NULL AND $where", $args)->fetchColumn();
    $at = max(1, min((int)($_GET['p'] ?? 1), max(1, (int)ceil($total / $size))));
    return [q('SELECT * FROM ' . PICTURES . " WHERE deleted_at IS NULL AND $where ORDER BY taken_at DESC, id DESC LIMIT " . $size . ' OFFSET ' . ($at - 1) * $size, $args)->fetchAll(), $total, $at];
}
