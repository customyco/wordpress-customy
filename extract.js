const fs = require('fs');
const file = '/Users/chris/Downloads/plugin_dely/includes/admin/class-eds-admin-page.php';
let content = fs.readFileSync(file, 'utf8');

const cssMatch = content.match(/<style>([\s\S]*?)<\/style>/);
const jsMatch = content.match(/<script>([\s\S]*?)<\/script>/);

if (cssMatch && jsMatch) {
    const css = cssMatch[1].trim();
    let js = jsMatch[1].trim();

    // Replace API constants
    js = js.replace(/const A = '<\?= \$api \?>', N = '<\?= \$nonce \?>', ADM = '<\?= \$adm \?>';/, 'const A = typeof edsData !== "undefined" ? edsData.api : "", N = typeof edsData !== "undefined" ? edsData.nonce : "", ADM = typeof edsData !== "undefined" ? edsData.adm : "";');

    fs.mkdirSync('/Users/chris/Downloads/plugin_dely/assets/admin/css', { recursive: true });
    fs.mkdirSync('/Users/chris/Downloads/plugin_dely/assets/admin/js', { recursive: true });

    fs.writeFileSync('/Users/chris/Downloads/plugin_dely/assets/admin/css/eds-admin.css', css);
    fs.writeFileSync('/Users/chris/Downloads/plugin_dely/assets/admin/js/eds-admin.js', js);

    // Remove the blocks from original file
    content = content.replace(/<style>[\s\S]*?<\/style>/, '');
    content = content.replace(/<script>[\s\S]*?<\/script>/, '');

    fs.writeFileSync(file, content);
    console.log("Extraction OK");
} else {
    console.log("Regex mismatched or missing tags. CSS: ", !!cssMatch, " JS: ", !!jsMatch);
}
