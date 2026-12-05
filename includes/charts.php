<?php
declare(strict_types=1);
// Графики на чистом SVG: без JS и внешних библиотек.

function chart_abbr(float $v): string
{
    if ($v >= 1e6) return rtrim(rtrim(number_format($v / 1e6, 1, ',', ''), '0'), ',') . ' млн';
    if ($v >= 1e3) return rtrim(rtrim(number_format($v / 1e3, 1, ',', ''), '0'), ',') . ' тыс';
    return (string)round($v);
}

/** Сгруппированные столбцы. $series: [['name','color','values'=>[cents...]], ...] */
function chart_bars(array $labels, array $series, string $cur): string
{
    $n = count($labels);
    if ($n === 0) return '';
    $W = 720; $H = 290; $pl = 58; $pr = 8; $pt = 12; $pb = 34;
    $max = 1;
    foreach ($series as $s) foreach ($s['values'] as $v) $max = max($max, $v);
    $mm = $max / 100;
    $exp = floor(log10($mm));
    $f = $mm / pow(10, $exp);
    $nf = $f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 2.5 ? 2.5 : ($f <= 5 ? 5 : 10)));
    $niceMax = $nf * pow(10, $exp);
    $ph = $H - $pt - $pb; $pw = $W - $pl - $pr; $gw = $pw / $n; $k = count($series);
    $bw = max(3, min(20, ($gw * 0.78 - ($k - 1) * 2) / $k));
    $inner = $k * $bw + ($k - 1) * 2;

    $o = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="chart" role="img" aria-label="График по периодам">';
    for ($i = 0; $i <= 4; $i++) {
        $y = $pt + $ph - $ph * $i / 4;
        $o .= '<line x1="' . $pl . '" x2="' . ($W - $pr) . '" y1="' . round($y, 1) . '" y2="' . round($y, 1) . '" class="grid"/>';
        $o .= '<text x="' . ($pl - 8) . '" y="' . round($y + 4, 1) . '" class="axis" text-anchor="end">' . e(chart_abbr($niceMax * $i / 4)) . '</text>';
    }
    $step = max(1, (int)ceil($n / 10));
    foreach ($labels as $i => $lab) {
        $x0 = $pl + $i * $gw + ($gw - $inner) / 2;
        foreach ($series as $j => $s) {
            $v = $s['values'][$i] ?? 0;
            if ($v <= 0) continue;
            $h = max(3, $v / 100 / $niceMax * $ph);
            $o .= '<rect class="bar" style="animation-delay:' . ($i * 22) . 'ms" x="' . round($x0 + $j * ($bw + 2), 1) . '" y="' . round($pt + $ph - $h, 1)
                . '" width="' . round($bw, 1) . '" height="' . round($h, 1) . '" rx="' . round(min(5, $bw / 2), 1) . '" fill="' . e($s['color']) . '">'
                . '<title>' . e($lab . ' · ' . $s['name'] . ': ' . fmt_money((int)$v, $cur)) . '</title></rect>';
        }
        if ($i % $step === 0) {
            $o .= '<text x="' . round($pl + $i * $gw + $gw / 2, 1) . '" y="' . ($H - 12) . '" class="axis" text-anchor="middle">' . e($lab) . '</text>';
        }
    }
    return $o . '</svg>';
}

/** Кольцевая диаграмма. $slices: [['label','value','color'], ...] */
function chart_donut(array $slices, string $top, string $bottom): string
{
    $total = array_sum(array_column($slices, 'value'));
    if ($total <= 0) return '';
    $r = 70; $c = 2 * M_PI * $r; $acc = 0.0;
    $o = '<svg viewBox="0 0 200 200" class="donut" role="img" aria-label="Диаграмма долей">';
    $o .= '<circle cx="100" cy="100" r="70" fill="none" stroke="#f3ede3" stroke-width="26"/>';
    foreach ($slices as $s) {
        if ($s['value'] <= 0) continue;
        $len = $s['value'] / $total * $c;
        $d = max(0.5, $len - (count($slices) > 1 ? 2.5 : 0));
        $o .= '<circle cx="100" cy="100" r="70" fill="none" stroke="' . e($s['color']) . '" stroke-width="26" stroke-dasharray="'
            . round($d, 2) . ' ' . round($c, 2) . '" stroke-dashoffset="-' . round($acc, 2) . '" transform="rotate(-90 100 100)">'
            . '<title>' . e($s['label'] . ': ' . round($s['value'] / $total * 100) . '%') . '</title></circle>';
        $acc += $len;
    }
    $o .= '<text x="100" y="96" text-anchor="middle" class="d-top">' . e($top) . '</text>';
    $o .= '<text x="100" y="116" text-anchor="middle" class="d-bot">' . e($bottom) . '</text>';
    return $o . '</svg>';
}

/** Стопка перекрывающихся аватаров. */
function avatar_stack(array $ids, int $max = 4): string
{
    $o = '<span class="stack">';
    foreach (array_slice($ids, 0, $max) as $id) $o .= avatar((int)$id, 'sm');
    if (count($ids) > $max) $o .= '<span class="av sm more">+' . (count($ids) - $max) . '</span>';
    return $o . '</span>';
}
