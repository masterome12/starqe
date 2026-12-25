<?php
/**
 * Builds assets/css/icons.css, the site's own icon set.
 *
 *   php tools/build_icons.php
 *
 * Icons are drawn on a 24x24 grid with one 1.8 stroke and square-ish
 * joins, and applied as CSS masks, so they take the text colour in light
 * and dark mode. Markup stays <i class="bi bi-name"></i>. To add one, add
 * a line below and run this again; it fails if a page uses a name that is
 * not drawn here.
 */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

$pin   = 'M12 21.5s-7-6.4-7-11.7a7 7 0 0 1 14 0c0 5.3-7 11.7-7 11.7z';
$cal   = 'M4 6h16v14.5H4z M4 10.5h16 M8 3.5V7 M16 3.5V7';
$user  = 'M12 11.5a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M4.5 20.5c.5-4 3.4-6 7.5-6s7 2 7.5 6';
$userL = 'M9.5 11.5a4 4 0 1 0 0-8 4 4 0 0 0 0 8z M2.5 20.5c.5-4 3-6 7-6 1.8 0 3.3.4 4.500 1.200';
$ring  = 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18z';
$heart = 'M12 20.500S3.500 15.600 3.500 9.400A4.600 4.600 0 0 1 12 7a4.600 4.600 0 0 1 8.500 2.400c0 6.200-8.500 11.100-8.500 11.100z';
$bolt  = 'M13 2.500 5 13.500h6l-1 8 8-11h-6z';
$flag  = 'M5.500 21.500v-18 M5.500 4.500h13l-3 4.500 3 4.500h-13';
$map   = 'M3.500 6.500 9 4l6 2.500L20.500 4v13.500L15 20l-6-2.500L3.500 20z M9 4v13.500 M15 6.500V20';
$ev    = 'M4.500 20.500v-15a2 2 0 0 1 2-2h5a2 2 0 0 1 2 2v15 M3 20.500h12 M9.700 7 7.500 11h3l-2.200 4 M13.500 12.500h1.500a1.500 1.500 0 0 1 1.500 1.500v2.500a1.700 1.700 0 0 0 3.500 0V9.500l-3-3 M18 7.500V10h2';
$lock  = 'M5 10.500h14v10H5z M8 10.500V7.500a4 4 0 0 1 8 0v3';
$shield= 'M12 3 4.500 5.800v5.700c0 4.600 3 7.900 7.500 9.500 4.500-1.600 7.500-4.900 7.500-9.500V5.800z';
$list  = 'M4 6h16 M4 12h16 M4 18h16';
$cycle = 'M19.500 9A8 8 0 0 0 5 8 M5 3.500V8h4.500 M4.500 15A8 8 0 0 0 19 16 M19 20.500V16h-4.500';
$sign  = 'M12 3v18 M5 5.500h12l2.500 2.500-2.500 2.500H5z M8.500 21h7';

// name => path; a leading '#' means filled, with '|' separating a filled
// shape from strokes knocked out of it.
$icons = [
 'activity'=>'M3 12h4l3-8 4 16 3-8h4', 'arrow-clockwise'=>'M19.500 12a7.500 7.500 0 1 1-2.500-5.600 M17.500 2.500v4.300h-4.300',
 'arrow-left'=>'M20 12H4.500 M10.500 6l-6 6 6 6', 'arrow-right'=>'M4 12h15.500 M13.500 6l6 6-6 6', 'arrow-up'=>'M12 20V4.500 M6 10.500l6-6 6 6',
 'arrow-up-right'=>'M6 18 17.500 6.500 M8.500 6.500h9v9', 'arrow-down-right'=>'M6 6l11.500 11.500 M17.500 8.500v9h-9', 'arrow-repeat'=>$cycle,
 'bar-chart'=>'M3.500 20.500h17 M6.500 20.500V13 M12 20.500V4.500 M17.500 20.500V9', 'bar-chart-line'=>'M3.500 3.500v17h17 M7 15l4-4.500 3 2.500 5.500-6.500',
 'box-arrow-in-right'=>'M10.500 4h9v16h-9 M3 12h11 M10 8l4 4-4 4', 'box-arrow-right'=>'M13.500 4h-9v16h9 M9.500 12H21 M17 8l4 4-4 4',
 'calendar3'=>$cal, 'calendar-check'=>$cal.' M8.500 15.300l2.300 2.200 4.500-4.300', 'calendar-check-fill'=>$cal.' M8.500 15.300l2.300 2.200 4.500-4.300',
 'calendar-clock'=>'M20 10V6H4v14.500h7 M4 10.500h9 M8 3.500V7 M16 3.500V7 M17 21.500a4.500 4.500 0 1 0 0-9 4.500 4.500 0 0 0 0 9z M17 14.800v2.400l1.600 1',
 'calendar-plus'=>$cal.' M12 12.800v5 M9.500 15.300h5', 'calendar-x'=>$cal.' M9.800 13.300l4.400 4.400 M14.200 13.300l-4.400 4.400',
 'camera-fill'=>'M3.500 7.500h4L9 5h6l1.500 2.500h4v12h-17z M12 16.500a3.300 3.300 0 1 0 0-6.600 3.300 3.300 0 0 0 0 6.600z',
 'chat'=>'M4 4.500h16v12h-9l-5 4v-4H4z M8 9h8 M8 12.500h5',
 'check'=>'M5 12.500l4.500 4.500L19 7.500', 'check2'=>'M5 12.500l4.500 4.500L19 7.500', 'check-lg'=>'M5 12.500l4.500 4.500L19 7.500', 'check-all'=>'M2.500 12.500 7 17l8.500-9.500 M11.500 16l1 1L21 7.500',
 'check-circle'=>$ring.' M8 12.300l2.800 2.700 5.200-5.500', 'check-circle-fill'=>$ring.' M8 12.300l2.800 2.700 5.200-5.500',
 'chevron-left'=>'M15 5l-7 7 7 7', 'chevron-right'=>'M9 5l7 7-7 7', 'clock'=>$ring.' M12 7v5.300l3.500 2', 'clock-history'=>'M4.500 7.500a9 9 0 1 1-1.400 5.500 M4 3.500v4.300h4.300 M12 7.500v5l3.500 2',
 'cpu'=>'M6.500 6.500h11v11h-11z M10 10h4v4h-4z M9.500 3v3.500 M14.500 3v3.500 M9.500 17.500V21 M14.500 17.500V21 M3 9.500h3.500 M3 14.500h3.500 M17.500 9.500H21 M17.500 14.500H21',
 'crosshair'=>'M12 18.500a6.500 6.500 0 1 0 0-13 6.500 6.500 0 0 0 0 13z M12 2.500v5 M12 16.500v5 M2.500 12h5 M16.500 12h5', 'currency-exchange'=>'M7.500 21V4h5a4.500 4.500 0 0 1 0 9h-5 M4.500 7h15 M4.500 10h15',
 'diagram-3'=>'M9.500 3.500h5v4h-5z M3 16.500h5v4H3z M9.500 16.500h5v4h-5z M16 16.500h5v4h-5z M12 7.500v9 M5.500 16.500V12h13v4.500', 'download'=>'M12 3.500V15 M7 10.500l5 5 5-5 M4 20.500h16',
 'envelope'=>'M3 5.500h18v13H3z M3.500 6.500 12 13l8.500-6.500', 'ev-station'=>$ev, 'ev-station-fill'=>$ev,
 'exclamation-circle'=>$ring.' M12 7.500v5.500 M12 16.200v.3', 'exclamation-triangle-fill'=>'M12 3.500 2.500 20h19z M12 10v4.500 M12 17.200v.3',
 'eye'=>'M2.500 12S6 5.500 12 5.500 21.500 12 21.500 12 18 18.500 12 18.500 2.500 12 2.500 12z M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6z', 'eye-slash'=>'M4 4l16 16 M9.500 5.900A9 9 0 0 1 12 5.500c6 0 9.500 6.500 9.500 6.500a17 17 0 0 1-3 3.700 M6.300 7.500A17 17 0 0 0 2.500 12S6 18.500 12 18.500a9 9 0 0 0 4-.9 M10 10a3 3 0 0 0 4 4',
 'flag'=>$flag, 'flag-fill'=>$flag, 'flag-check'=>'M5.500 21.500v-18 M5.500 4.500h14v10h-14 M9.500 9.500l2 2 4-4', 'gear'=>'M12 15.200a3.200 3.200 0 1 0 0-6.400 3.200 3.200 0 0 0 0 6.400z M10.300 3h3.400l.5 2.700 1.900 1.100 2.600-.9 1.700 2.900-2.100 1.800v2.800l2.100 1.800-1.700 2.900-2.600-.9-1.900 1.100-.5 2.700h-3.400l-.5-2.700-1.900-1.100-2.600.9-1.700-2.900 2.100-1.800v-2.800L3.600 8.800l1.700-2.900 2.600.9 1.900-1.100z',
 'geo-alt'=>$pin.' M12 12.300a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5z', 'geo-alt-fill'=>$pin.' M12 12.300a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5z', 'geo-alt-slash'=>'M4 3.500l16 17 M7.800 4.200A7 7 0 0 1 19 9.800c0 1.700-.8 3.600-1.800 5.300 M5.300 8c-.8 5.500 6.700 13.500 6.700 13.500s1.400-1.300 3-3.200',
 'grid-3x3-gap'=>'M3.500 3.500h7v7h-7z M13.500 3.500h7v7h-7z M3.500 13.500h7v7h-7z M13.500 13.500h7v7h-7z', 'heart'=>$heart, 'heart-fill'=>'#'.$heart, 'hourglass-split'=>'M6 3.500h12 M6 20.500h12 M7.500 3.500v3.300L12 12l4.500-5.200V3.500 M7.500 20.500v-3.300L12 12l4.500 5.200v3.300',
 'house-door'=>'M3.500 11 12 3.800 20.500 11 M5.500 9.500v11h13v-11 M10 20.500v-6h4v6', 'info-circle'=>$ring.' M12 11v5.500 M12 7.500v.3', 'info-circle-fill'=>$ring.' M12 11v5.500 M12 7.500v.3',
 'lightning'=>$bolt, 'lightning-charge'=>$bolt, 'lightning-charge-fill'=>'#'.$bolt, 'list'=>$list, 'list-ul'=>'M8.500 6H20 M8.500 12H20 M8.500 18H20 M4 6h.8 M4 12h.8 M4 18h.8', 'list-ol'=>'M9.500 6H20 M9.500 12H20 M9.500 18H20 M3.500 4.500 5 4v4.500 M3.500 15.500h2.500L3.500 20H6',
 'lock'=>$lock, 'unlock'=>'M5 10.500h14v10H5z M8 10.500V7.500a4 4 0 0 1 7.700-1.500', 'map'=>$map, 'map-fill'=>$map, 'moon'=>'M20 14.300A8.500 8.500 0 0 1 9.700 4 8.500 8.500 0 1 0 20 14.300z',
 'pencil'=>'M4 20l1-4.500L16.500 4 20 7.500 8.500 19z M14 6.500l3.500 3.500', 'people'=>$userL.' M16 4a4 4 0 0 1 0 7.300 M17 14.700c2.600.6 4.200 2.500 4.500 5.800', 'people-fill'=>$userL.' M16 4a4 4 0 0 1 0 7.300 M17 14.700c2.600.6 4.200 2.500 4.500 5.800', 'person'=>$user,
 'person-check'=>$userL.' M15 18l2.300 2.200 4.200-4.500', 'person-circle'=>$ring.' M12 12.500a3 3 0 1 0 0-6 3 3 0 0 0 0 6z M6 18.500c.8-2.300 3-3.500 6-3.500s5.200 1.200 6 3.500', 'person-gear'=>$userL.' M18.500 20.500a2.500 2.500 0 1 0 0-5 2.500 2.500 0 0 0 0 5z M18.500 14v1.500 M18.500 20.500V22 M14.500 18H16 M21 18h1.500', 'person-plus'=>$userL.' M18.500 14.500v6 M15.500 17.500h6', 'person-x'=>$userL.' M16 15.500l4.500 4.500 M20.500 15.500 16 20',
 'pie-chart'=>'M20.500 14A9 9 0 1 1 10 3.500V14z M14 3.200A8.500 8.500 0 0 1 20.800 10H14z', 'play-circle'=>$ring.' M10 8.500v7l5.500-3.500z', 'play-fill'=>'#M7 4.500v15l12-7.500z', 'plug'=>'M9 3v5 M15 3v5 M6.500 8h11v3.500a5.500 5.500 0 0 1-11 0z M12 17v4.500', 'plus-circle'=>$ring.' M12 8v8 M8 12h8', 'plus-lg'=>'M12 4.500v15 M4.500 12h15',
 'receipt'=>'M5 3.500h14v17l-2.300-1.500-2.400 1.500L12 19l-2.300 1.500L7.300 19 5 20.500z M8.500 8.500h7 M8.500 12.500h7', 'search'=>'M10.500 17a6.500 6.500 0 1 0 0-13 6.500 6.500 0 0 0 0 13z M15.300 15.300l5.200 5.200', 'shield-check'=>$shield.' M8.500 12l2.500 2.400 4.500-4.700', 'shield-lock'=>$shield.' M9 11.500h6v4H9z M10.300 11.500V10a1.700 1.700 0 0 1 3.400 0v1.500',
 'sign-turn-right'=>'M6 20.500V12a3 3 0 0 1 3-3h10 M15 4.500 19.500 9 15 13.500', 'signpost'=>$sign, 'signpost-2'=>'M12 2.500v19 M12 4.500h5.500L20 6.800 17.500 9H12 M12 11.500H6.500L4 13.700 6.500 16H12', 'signpost-2-fill'=>'M12 2.500v19 M12 4.500h5.500L20 6.800 17.500 9H12 M12 11.500H6.500L4 13.700 6.500 16H12', 'signpost-split'=>'M12 21.500V13 M12 13 6 7 M12 13l6-6 M6 11V6.500h4.500 M13.500 6.500H18V11',
 'sliders'=>'M4 7h9 M17.500 7H20 M4 17h2.500 M11 17h9 M15.300 9.200a2.200 2.200 0 1 0 0-4.400 2.200 2.200 0 0 0 0 4.400z M8.700 19.200a2.200 2.200 0 1 0 0-4.400 2.200 2.200 0 0 0 0 4.400z', 'speedometer2'=>'M4.500 18.500a9 9 0 1 1 15 0z M12 14l4-4.500 M12 6v1.500 M6.500 12.500H8',
 'sun'=>'M12 16.500a4.500 4.500 0 1 0 0-9 4.500 4.500 0 0 0 0 9z M12 2v2 M12 20v2 M2 12h2 M20 12h2 M5 5l1.400 1.400 M17.600 17.600 19 19 M19 5l-1.400 1.400 M6.400 17.600 5 19',
 'tools'=>'M14.500 6.500a4.500 4.500 0 0 1 5.700-2.800l-2.700 2.700.4 2.200 2.200.4 1.200-1.200a4.500 4.500 0 0 1-6.300 4.200L7.500 20a2.300 2.300 0 0 1-3.500-3.300l8.300-7.500', 'trash'=>'M4 6.500h16 M9 6.500v-3h6v3 M6 6.500l1 14h10l1-14 M10 10.500v6 M14 10.500v6', 'trophy'=>'M7.500 3.500h9V10a4.500 4.500 0 0 1-9 0z M7.500 5.500H4c0 3.300 1.300 5 3.800 5.500 M16.500 5.500H20c0 3.300-1.300 5-3.800 5.500 M12 14.500v4 M8 20.500h8',
 'wifi-off'=>'M4 4l16 16 M2.500 9.500A14 14 0 0 1 7 6.700 M11 5.500a14 14 0 0 1 10.500 4 M6 13.200a9 9 0 0 1 4.500-2.300 M15.500 11.800a9 9 0 0 1 2.500 1.500 M9.500 16.700a4 4 0 0 1 5 0 M12 20v.3', 'x'=>'M6 6l12 12 M18 6 6 18', 'x-lg'=>'M5 5l14 14 M19 5 5 19', 'x-circle'=>$ring.' M8.700 8.700l6.600 6.600 M15.300 8.700l-6.600 6.600', 'x-circle-fill'=>$ring.' M8.700 8.700l6.600 6.600 M15.300 8.700l-6.600 6.600',
];

$root = dirname(__DIR__);
$used = [];
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $f) {
    if (!preg_match('/\.(php|js)$/', $f->getPathname()) || preg_match('#[\\\\/](tools|docs|\.git)[\\\\/]#', $f->getPathname())) continue;
    preg_match_all('/\bbi-([a-z0-9]+(?:-[a-z0-9]+)*)(?![a-z0-9]|-[\'$\{<])/', file_get_contents($f->getPathname()), $m);
    foreach ($m[1] as $n) $used[$n] = true;
}
$missing = array_diff(array_keys($used), array_keys($icons));
if ($missing) { fwrite(STDERR, 'Not drawn: ' . implode(', ', $missing) . "\n"); exit(1); }

$css = "/* Generated by tools/build_icons.php - edit the drawings there. */\n"
     . ".bi{display:inline-block;line-height:1}\n"
     . ".bi::before{content:'';display:inline-block;width:1.15em;height:1.15em;vertical-align:-.2em;background:currentColor;"
     . "-webkit-mask:var(--i) center/contain no-repeat;mask:var(--i) center/contain no-repeat}\n";
foreach ($icons as $name => $d) {
    $fill = $d[0] === '#';
    $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="' . ($fill ? '#000' : 'none')
         . '" stroke="#000" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="'
         . preg_replace('/(\.\d*?)0+(?=\D|$)/', '$1', ltrim($d, '#')) . '"/></svg>';
    $css .= ".bi-$name{--i:url(\"data:image/svg+xml," . str_replace(['"','#','<','>'], ["'",'%23','%3C','%3E'], $svg) . "\")}\n";
}
file_put_contents("$root/assets/css/icons.css", $css);
echo count($icons) . ' icons, ' . count($used) . ' used, ' . round(strlen($css) / 1024) . " KB\n";
