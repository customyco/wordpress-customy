const fullHTML = '<div style="background-color: #f3f4f6; padding: 40px; text-align: center; border-radius: 12px; font-family: sans-serif;">\n  <h2 style="color: #111; margin-bottom: 10px;">{{titulo}}</h2>\n  <p style="color: #666; margin: 0;">{{descripcion}}</p>\n</div>';
const keys = [];
let i = 0;
while (i < fullHTML.length) {
    const start = fullHTML.indexOf('{{', i);
    if (start === -1) break;
    const end = fullHTML.indexOf('}}', start + 2);
    if (end === -1) break;

    const varName = fullHTML.substring(start + 2, end).trim();
    if (/^[a-zA-Z0-9_]+$/.test(varName) && varName.length > 0) {
        if (!keys.includes(varName)) keys.push(varName);
    }
    i = end + 2;
}
console.log(keys);
