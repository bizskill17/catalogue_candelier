<?php
// All pictures of one category as an A4 PDF: 4 on a page, the name below each.
declare(strict_types=1);
require __DIR__ . '/lib/app.php';
require __DIR__ . '/lib/auth.php';
require __DIR__ . '/lib/fpdf/fpdf.php';
startSession();
if (!me()) go(url('login'));
session_write_close();
$c = category((int)($_GET['id'] ?? 0)) ?? fail(404, 'No such category.');
$rows = q('SELECT id, name, file_path FROM ' . PICTURES . ' WHERE deleted_at IS NULL AND ' . IN_CATEGORY . ' ORDER BY name, id', [$c['id']])->fetchAll();
if (is_string($_GET['ids'] ?? null)) {      // only the selected pictures
    $only = array_flip(array_map('intval', explode(',', $_GET['ids'])));
    $rows = array_values(array_filter($rows, fn($p) => isset($only[(int)$p['id']])));
}
usort($rows, fn($a, $b) => ((string)$a['name'] === '') <=> ((string)$b['name'] === '') ?: strnatcasecmp((string)$a['name'], (string)$b['name']) ?: $a['id'] <=> $b['id']);
if (!$rows) fail(404, 'There are no pictures to print.');
@set_time_limit(600);
@ini_set('memory_limit', '768M');
function latin(string $s): string { return (string)iconv('UTF-8', 'CP1252//TRANSLIT', $s); }

class Catalogue extends FPDF
{
    public string $title2 = ''; public array $firm = []; public float $gridTop = 0;
    function Header(): void
    {
        $x = 12; $logo = DATA_DIR . '/logo.png';
        if ($this->firm['has_logo'] && is_file($logo)) {
            [$w, $h] = getimagesize($logo); $r = min(40 / $w, 14 / $h);
            $this->Image($logo, $x, 9 + (14 - $h * $r) / 2, $w * $r, $h * $r); $x += $w * $r + 4;
        }
        $this->SetTextColor(38, 50, 74);
        $this->SetFont('Helvetica', 'B', 13); $this->SetXY($x, 10); $this->Cell(100, 6, $this->fit(latin($this->firm['name']), 100));
        $this->SetFont('Helvetica', '', 10); $this->SetXY($x, 16); $this->Cell(100, 5, $this->fit(latin($this->firm['mobile']), 100));
        $any = $this->firm['name'] !== '' || $this->firm['mobile'] !== '' || $this->firm['has_logo'];
        $y = $any ? 26 : 11;
        if ($any) { $this->SetDrawColor(200, 160, 80); $this->SetLineWidth(0.5); $this->Line(12, 25, 198, 25); }
        $this->SetFont('Helvetica', 'B', 16); $this->SetXY(12, $y); $this->Cell(186, 10, $this->fit(latin($this->title2), 186), 0, 0, 'C');
        $this->gridTop = $y + 12;
    }
    function Footer(): void { $this->SetY(-11); $this->SetFont('Helvetica', '', 9); $this->SetTextColor(100, 108, 124); $this->Cell(0, 6, $this->PageNo() . ' / {nb}', 0, 0, 'C'); }
    function fit(string $s, float $w): string
    {
        if ($this->GetStringWidth($s) <= $w - 2) return $s;
        while ($s !== '' && $this->GetStringWidth($s . '...') > $w - 2) $s = substr($s, 0, -1);
        return rtrim($s) . '...';
    }
}
$pdf = new Catalogue();
$pdf->firm = company(); $pdf->title2 = $c['name'];
$pdf->SetTitle($c['name'], true); $pdf->SetAutoPageBreak(false); $pdf->AliasNbPages();
$w = 90; $gap = 6;
foreach ($rows as $i => $p) {
    if ($i % 4 === 0) $pdf->AddPage();
    $h = (283 - $pdf->gridTop - 4) / 2; $box = $h - 11;
    $x = 12 + ($i % 2) * ($w + $gap); $y = $pdf->gridTop + intdiv($i % 4, 2) * ($h + 4);
    $file = smaller($p, 'print');
    if ($file) {
        [$iw, $ih] = getimagesize($file); $r = min($w / $iw, $box / $ih);
        $pdf->Image($file, $x + ($w - $iw * $r) / 2, $y + ($box - $ih * $r) / 2, $iw * $r, $ih * $r, 'JPG');
    }
    $pdf->SetFont('Helvetica', 'B', 11); $pdf->SetTextColor(30, 36, 48); $pdf->SetXY($x, $y + $box + 1.5);
    $pdf->Cell($w, 7, $pdf->fit(latin((string)$p['name']), $w), 0, 0, 'C');
}
$pdf->Output('D', (trim(preg_replace('/[^A-Za-z0-9_-]+/', ' ', $c['name'])) ?: 'Category') . '.pdf');
