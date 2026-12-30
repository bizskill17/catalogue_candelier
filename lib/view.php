<?php
// Page frame and picture grid.
declare(strict_types=1);
function top(string $title, string $page = ''): void
{
    $me = $page === '' ? null : me();
    $v = (string)@filemtime(__DIR__ . '/../assets/style.css');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . e($title) . ' - Chandelier Catalogue</title><link rel="icon" href="assets/icon.svg"><link rel="stylesheet" href="assets/style.css?' . $v . '"></head><body' . ($me ? '' : ' class="plain"') . '>';
    if ($me) {
        $n = pendingCount();
        $items = ['pending' => 'Pending', 'categories' => 'Category Wise'] + (admin() ? ['category-master' => 'Category Master', 'users' => 'User Master', 'company' => 'Company Master', 'settings' => 'Settings'] : []);
        echo '<header><a class="brand" href="' . e(url('pending')) . '"><img src="assets/icon.svg" alt="" width="28" height="28">Chandelier Catalogue</a><nav>';
        foreach ($items as $k => $label) echo '<a href="' . e(url($k)) . '"' . ($k === $page ? ' aria-current="page"' : '') . '>' . $label . ($k === 'pending' && $n ? ' <b>' . $n . '</b>' : '') . '</a>';
        echo '</nav><form method="post" action="' . e(url('logout')) . '">' . token() . '<span>' . e($me['name']) . '</span><button class="quiet">Log out</button></form></header>';
    }
    echo '<main>';
    if (isset($_SESSION['flash'])) { [$t, $bad] = $_SESSION['flash']; unset($_SESSION['flash']); echo '<p class="flash' . ($bad ? ' bad" role="alert' : '" role="status') . '">' . e($t) . '</p>'; }
}
function bottom(): void { echo '</main><script src="assets/app.js?' . (string)@filemtime(__DIR__ . '/../assets/app.js') . '"></script></body></html>'; }
function options(array $cats, int $selected = 0, string $first = 'Select category'): string
{
    $o = '<option value="">' . e($first) . '</option>';
    foreach ($cats as $c) $o .= '<option value="' . $c['id'] . '"' . ((int)$c['id'] === $selected ? ' selected' : '') . '>' . e($c['name']) . '</option>';
    return $o;
}
function pager(int $total, int $at, callable $link): void
{
    $pages = (int)ceil($total / PAGE_SIZE);
    if ($pages < 2) return;
    echo '<nav class="pager" aria-label="Pages">';
    for ($i = 1; $i <= $pages; $i++) echo '<a href="' . e($link($i)) . '"' . ($i === $at ? ' aria-current="page"' : '') . '>' . $i . '</a>';
    echo '</nav>';
}
/** One page of pictures: [rows, total, page number]. */
function pictures(string $where, array $args): array
{
    $total = (int)q('SELECT COUNT(*) FROM ' . PICTURES . " WHERE deleted_at IS NULL AND $where", $args)->fetchColumn();
    $at = max(1, min((int)($_GET['p'] ?? 1), max(1, (int)ceil($total / PAGE_SIZE))));
    return [q('SELECT * FROM ' . PICTURES . " WHERE deleted_at IS NULL AND $where ORDER BY taken_at DESC, id DESC LIMIT " . PAGE_SIZE . ' OFFSET ' . ($at - 1) * PAGE_SIZE, $args)->fetchAll(), $total, $at];
}
