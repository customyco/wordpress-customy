# Elementor Design System (EDS) Plugin

> Crea y edita páginas de Elementor programáticamente usando templates y variables. Funciona en **cualquier WordPress con Elementor** instalado.

---

## 🚀 Instalación

1. Copia la carpeta `plugin_dely` (o renómbrala a `elementor-design-system`) a `/wp-content/plugins/`
2. Activa el plugin desde **WP Admin → Plugins → Activar "Elementor Design System"**
3. Para el Admin UI de React, compila los assets:
   ```bash
   cd elementor-design-system
   npm install
   npm run build
   ```

**Requisitos:**
- WordPress 6.0+
- PHP 8.0+
- Elementor 3.18+ (para containers)

---

## 🎨 Uso — REST API

### Autenticación
Usa [WordPress Application Passwords](https://make.wordpress.org/core/2020/11/05/application-passwords-integration-guide/) o JWT.

```bash
# Ejemplo con Application Password
AUTH="$(echo -n 'admin:tu_app_password' | base64)"
```

### Crear una página

```bash
curl -X POST "https://tu-sitio.com/wp-json/eds/v1/pages" \
  -H "Authorization: Basic $AUTH" \
  -H "Content-Type: application/json" \
  -d '{
    "template_id": "landing-saas",
    "page_title": "Mi Landing Page",
    "page_slug": "mi-landing",
    "status": "draft",
    "variables": {
      "brand": {
        "primary_color": "#6C63FF",
        "secondary_color": "#2D2B55"
      },
      "hero": {
        "headline": "Automatiza tu Marketing",
        "subheadline": "WhatsApp, Email, SMS en una sola plataforma",
        "cta_primary_text": "Empezar Gratis",
        "cta_primary_url": "https://app.tuproducto.com/signup",
        "show_video": false
      },
      "features": {
        "visible": true,
        "section_title": "Todo lo que necesitas",
        "items": [
          { "icon": "fab fa-whatsapp", "title": "WhatsApp API", "description": "Integración oficial" },
          { "icon": "fas fa-envelope", "title": "Email Marketing", "description": "Campañas automatizadas" }
        ]
      },
      "testimonials": { "visible": false },
      "pricing": { "visible": false },
      "footer_cta": {
        "headline": "¿Listo para crecer?",
        "cta_text": "Crear cuenta gratis",
        "cta_url": "/signup"
      }
    }
  }'
```

**Response 201:**
```json
{
  "page_id": 1234,
  "page_url": "https://tu-sitio.com/mi-landing/",
  "edit_url": "https://tu-sitio.com/wp-admin/post.php?post=1234&action=elementor",
  "status": "draft",
  "template_used": "landing-saas"
}
```

### Endpoints disponibles

| Método | Endpoint | Descripción |
|--------|----------|-------------|
| `GET` | `/eds/v1/templates` | Lista todos los templates |
| `GET` | `/eds/v1/templates/{id}/schema` | Schema de variables |
| `POST` | `/eds/v1/pages` | Crear página |
| `GET` | `/eds/v1/pages` | Listar páginas EDS |
| `GET` | `/eds/v1/pages/{id}` | Info de una página |
| `PUT` | `/eds/v1/pages/{id}` | Actualizar variables |
| `DELETE` | `/eds/v1/pages/{id}` | Eliminar (trash) |
| `POST` | `/eds/v1/pages/{id}/duplicate` | Duplicar |

---

## 🖥️ Uso — WP Admin UI

Navega a **WP Admin → Elementor → Design System**

- **Mis Páginas** — Lista de páginas creadas con EDS y acciones
- **Templates** — Galería de templates disponibles
- **+ Nueva Página** — Selecciona template → llena el formulario dinámico → crea

---

## ⌨️ Uso — WP-CLI

```bash
# Listar templates
wp eds templates list

# Ver schema de un template
wp eds templates schema landing-saas

# Crear página con variables inline
wp eds pages create \
  --template=landing-saas \
  --title="Test Landing" \
  --set="brand.primary_color=#FF6B35" \
  --set="hero.headline=Mi Producto" \
  --set="features.visible=true"

# Crear desde archivo JSON de variables
wp eds pages create \
  --template=landing-saas \
  --title="Landing desde JSON" \
  --variables=./variables.json

# Actualizar una página existente
wp eds pages update 1234 --set="hero.headline=Nuevo Título"

# Listar todas las páginas EDS
wp eds pages list

# Duplicar página
wp eds pages duplicate 1234 --title="Landing Copia v2"

# Exportar variables a JSON
wp eds pages export 1234 > vars.json

# Eliminar página
wp eds pages delete 1234
```

---

## 🔧 Crear un Template Personalizado

### Paso 1 — Diseña en Elementor

Crea tu página visualmente en Elementor.

### Paso 2 — Exporta el JSON

```sql
SELECT meta_value FROM wp_postmeta 
WHERE post_id = TU_PAGE_ID AND meta_key = '_elementor_data';
```

O exporta desde **Elementor → Save as Template → Export**.

### Paso 3 — Agrega Placeholders

Reemplaza valores hardcodeados por placeholders:

```json
{
  "title": "{{hero.headline}}",
  "background_color": "{{brand.primary_color}}"
}
```

Sintaxis especial:

| Sintaxis | Descripción |
|----------|-------------|
| `{{variable.path}}` | Reemplazo simple con dot notation |
| `{{_generate_id}}` | ID único de 8 chars para Elementor |
| `"__condition": "{{var}}"` | Condición — elimina el elemento si `false` |
| `"__condition": "{{v}} == value"` | Comparación con operador |
| `"{{__repeat:path:tpl}}"` | Repeater — genera N elementos de un array |

### Paso 4 — Crea el Schema

Crea `/templates/mi-template/schema.json`:

```json
{
  "template_id": "mi-template",
  "template_name": "Mi Template",
  "description": "Descripción del template",
  "version": "1.0.0",
  "variables": {
    "hero": {
      "type": "group",
      "label": "Hero Section",
      "children": {
        "headline": {
          "type": "text",
          "label": "Título",
          "required": true,
          "max_length": 80
        }
      }
    }
  }
}
```

**Tipos de variables soportados:**

| Tipo | Descripción |
|------|-------------|
| `text` | Campo de texto simple |
| `textarea` | Área de texto multilínea |
| `color` | Color HEX (`#rrggbb`) |
| `url` | URL (valida formato) |
| `image` | Imagen — acepta URL, base64, o attachment ID de WP |
| `boolean` | Verdadero/Falso (condicional) |
| `icon` | Clase de Font Awesome (ej: `fas fa-check`) |
| `group` | Grupo de variables relacionadas |
| `repeater` | Array de items con schema propio |
| `number` | Número con validación min/max |

### Paso 5 — Prueba

```bash
wp eds pages create --template=mi-template --title="Test" \
  --set="hero.headline=Prueba"
```

---

## 🔌 Extensibilidad — Hooks

```php
// Modificar variables antes de procesar
add_filter('eds_variables_before_process', function($variables, $template_id) {
    $variables['brand']['primary_color'] = get_option('mi_color_primario');
    return $variables;
}, 10, 2);

// Modificar el JSON final antes de guardarlo
add_filter('eds_elementor_data_before_save', function($data, $post_id, $template_id) {
    // Modifica el array de Elementor
    return $data;
}, 10, 3);

// Acción después de crear una página
add_action('eds_page_created', function($post_id, $template_id, $variables) {
    // Enviar webhook, email de notificación, etc.
    wp_remote_post('https://webhook.site/...', [
        'body' => json_encode(['page_id' => $post_id])
    ]);
}, 10, 3);

// Registrar templates externos (desde otro plugin)
add_action('eds_register_templates', function($registry) {
    $registry->register_external('mi-template', plugin_dir_path(__FILE__) . 'templates/mi-template');
});
```

---

## 🧪 Tests

```bash
composer install
./vendor/bin/phpunit --testdox
```

---

## 📝 Changelog

### v1.0.0
- Core Engine: Variable Engine, Conditional Engine, Media Handler, Style Injector, Schema Validator
- REST API completa (7 endpoints)
- WP Admin UI con React (dinámico desde schema)
- WP-CLI (8 comandos)
- Template `landing-saas` completo
- PHPUnit tests

---

## 📄 Licencia

Propietaria / Todos los derechos reservados. Queda estrictamente prohibida su distribución, copia, modificación o uso sin autorización expresa.
