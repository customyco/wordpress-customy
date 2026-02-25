<?php
$file = '/Users/chris/Downloads/plugin_dely/includes/admin/class-eds-admin-page.php';
$content = file_get_contents($file);

if (preg_match('/<style>(.*?)<\/style>/s', $content, $css_matches) && preg_match('/<script>(.*?)<\/script>/s', $content, $js_matches)) {
    $css = trim($css_matches[1]);
    $js = trim($js_matches[1]);
    
    // Create dirs
    $css_dir = dirname(dirname(__DIR__)) . '/assets/admin/css';
    $js_dir = dirname(dirname(__DIR__)) . '/assets/admin/js';
    @mkdir($css_dir, 0755, true);
    @mkdir($js_dir, 0755, true);
    
    // Clean up JS consts
    $js = preg_replace('/const A = \'.*?\', N = \'.*?\', ADM = \'.*?\';/', 'const A = edsData.api, N = edsData.nonce, ADM = edsData.adm;', $js);
    
    file_put_contents($css_dir . '/eds-admin.css', $css);
    file_put_contents($js_dir . '/eds-admin.js', $js);
    
    // Create new PHP content
    // Replace styles
    $content = preg_replace('/<style>.*?<\/style>/s', '', $content);
    // Replace script
    $content = preg_replace('/<script>.*?<\/script>/s', '', $content);
    
    file_put_contents($file, $content);
    echo "Extracted successfully.\n";
} else {
    echo "Files not found or regex failed.\n";
}
