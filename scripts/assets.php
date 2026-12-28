<?php

$root = dirname(__DIR__);
$dir = "$root/public/assets/brand";

// Generate application icons from the current round brand logo.
$round = imagecreatefrompng("$dir/mackbear-round.png");
foreach ([192 => 'icon-192.png', 512 => 'icon-512.png', 180 => 'apple-touch-icon.png', 32 => 'favicon.png'] as $size => $name) {
    $icon = imagecreatetruecolor($size, $size);
    imagefilledrectangle($icon, 0, 0, $size - 1, $size - 1, imagecolorallocate($icon, 246, 244, 230));
    imagealphablending($icon, true);
    $ratio = in_array($size, [192, 512]) ? .78 : ($size === 32 ? .96 : .88);
    $inner = (int) round($size * $ratio);
    $offset = (int) round(($size - $inner) / 2);
    imagecopyresampled($icon, $round, $offset, $offset, 0, 0, $inner, $inner, imagesx($round), imagesy($round));
    imagepng($icon, "$dir/$name");
}
copy("$dir/favicon.png", "$dir/mackbear-icon.png");
$png = file_get_contents("$dir/favicon.png");
file_put_contents("$root/public/favicon.ico", pack('vvv', 0, 1, 1).pack('CCCCvvVV', 32, 32, 0, 0, 1, 32, strlen($png), 22).$png);

$css = file_get_contents(sys_get_temp_dir().'/fonts.css');
preg_match_all('#/\* (latin|latin-ext) \*/\s*(@font-face\s*\{.*?\})#s', $css, $matches, PREG_SET_ORDER);
$result = '';
$downloaded = [];
foreach ($matches as $m) {
    $block = $m[2];
    preg_match('#url\((.*?)\)#', $block, $u);
    $url = $u[1];
    $file = basename(parse_url($url, PHP_URL_PATH));
    if (! isset($downloaded[$file])) {
        file_put_contents("$root/public/assets/fonts/$file", file_get_contents($url));
        $downloaded[$file] = true;
    }
    $result .= str_replace($url, '../fonts/'.$file, $block)."\n";
}
file_put_contents("$root/public/assets/css-fonts.css", $result);
echo "Fonts: ".count($downloaded).PHP_EOL;
