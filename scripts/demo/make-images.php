<?php

/**
 * @file
 * Draws the demo images: abstract hills under a sky, one palette each.
 *
 * They are illustrations, not photos, so nothing pretends to show a real
 * place. Run once; the output is committed:
 *
 *   ddev exec php scripts/demo/make-images.php
 */

declare(strict_types=1);

$out = __DIR__ . '/../../web/modules/custom/council_core/modules/council_demo/data/images';
if (!is_dir($out)) {
  mkdir($out, 0755, TRUE);
}

// Name => [sky top, sky bottom, sun, three hill colours from back to front].
$palettes = [
  'morning-hills' => ['#9fd3f2', '#f6e7c8', '#fff4d6', '#9dc59a', '#6fa86b', '#3f7a45'],
  'evening-hills' => ['#2c3e73', '#f29e6d', '#ffd9a0', '#6b5b8c', '#4a4170', '#2b2547'],
  'autumn-fields' => ['#b7d4e8', '#f3dfc1', '#fff1c9', '#d9a55b', '#b9773a', '#7d4a26'],
  'winter-valley' => ['#c9d6e3', '#eef2f6', '#ffffff', '#a9b8c6', '#7f93a8', '#566b80'],
  'spring-meadow' => ['#8ccbe8', '#e3f4f9', '#fffbe0', '#b6dc8c', '#86c065', '#4f9a45'],
  'river-dusk' => ['#3a2f5b', '#e57f6b', '#ffcf8a', '#3f6f7a', '#2d5560', '#1b3840'],
];

foreach ($palettes as $name => $colours) {
  [$w, $h] = [1600, 900];
  $img = imagecreatetruecolor($w, $h);
  $rgb = static fn (string $hex): array => array_map('hexdec', str_split(ltrim($hex, '#'), 2));

  // Sky: a vertical gradient.
  [$top, $bottom] = [$rgb($colours[0]), $rgb($colours[1])];
  for ($y = 0; $y < $h; $y++) {
    $t = $y / ($h - 1);
    $c = array_map(static fn ($a, $b) => (int) round($a + ($b - $a) * $t), $top, $bottom);
    imageline($img, 0, $y, $w, $y, imagecolorallocate($img, ...$c));
  }

  // Sun.
  mt_srand(crc32($name));
  imagefilledellipse($img, mt_rand(300, 1300), mt_rand(220, 380), 180, 180, imagecolorallocate($img, ...$rgb($colours[2])));

  // Hills: three layers of sine waves, each lower and darker.
  foreach ([3, 4, 5] as $layer => $i) {
    $colour = imagecolorallocate($img, ...$rgb($colours[$i]));
    $base = 520 + $layer * 120;
    $amp = 70 - $layer * 15;
    $freq = mt_rand(8, 14) / 10000;
    $phase = mt_rand(0, 628) / 100;
    $points = [0, $h];
    for ($x = 0; $x <= $w; $x += 20) {
      $points[] = $x;
      $points[] = (int) round($base + $amp * sin($x * $freq * 3 + $phase) + $amp / 2 * sin($x * $freq * 7 + $phase * 2));
    }
    array_push($points, $w, $h);
    imagefilledpolygon($img, $points, $colour);
  }

  imagejpeg($img, "$out/$name.jpg", 72);
  echo "$name.jpg\n";
}
