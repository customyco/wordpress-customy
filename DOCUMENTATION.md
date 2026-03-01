# Documentación de Elementor Design System (EDS)

El plugin **Elementor Design System (EDS)** permite la creación y gestión de páginas de Elementor de forma programática utilizando plantillas (templates), componentes (blocks) y variables. Su diseño unifica layouts para aquellos escenarios donde se necesite autogenerar páginas con diseños o estructuras coherentes, como el uso masivo para agencias o multisitios.

Esta documentación unificada se divide en dos secciones principales: **No-Técnica** (orientada al usuario, administradores y casos de uso comerciales) y **Técnica** (orientada a desarrolladores, integración de APIs y código).

---

## 1. Documentación No-Técnica

### 1.1 ¿Qué es y para qué sirve?
EDS transforma Elementor en un motor dinámico impulsado por esquemas JSON. Permite crear páginas sin necesidad de arrastrar y soltar elementos manualmente; en su lugar, se utilizan "plantillas maestras" y "componentes" con "variables" (placeholders) que se rellenan automáticamente.

### 1.2 Casos de Uso
- **Agencias de Marketing:** Creación en masa de landing pages consistentes.
- **Comercio Electrónico / Inmobiliarias:** Generación automática de páginas de productos o propiedades de alta complejidad visual.
- **Top-Tier SEO y Generación por IA:** Incluye un gestor nativo de SEO optimizado para rastreadores y respuestas de IA (LLMs) usando esquemas JSON-LD (Search Generative Experience).

### 1.3 Características Principales
- **Sistema de Plantillas (Templates):** Útiles para generar páginas completas inyectando datos externos.
- **Bloques Reutilizables (Components/Blocks):** Elementos modulares (con soporte HTML básico auto-convertible a Elementor) inyectables dentro de cualquier template. ¡Soportan inyección automática de Google Fonts!
- **Propagación Automática:** Los cambios en un template o componente pueden verse reflejados automáticamente en las páginas creadas a partir de él.
- **Motor Condicional:** Capacidad de ocultar o mostrar partes del diseño de Elementor si se cumplen ciertas reglas definidas en el JSON (ej. ocultar sección de Testimonios si no hay reseñas).
- **Gestor de Revisiones (Revision Manager):** Guarda el historial completo de los componentes, plantillas y páginas como archivos `.json` recuperables para su posible restauración.
- **Integración Nativa con Gutenberg:** Un bloque oficial (`eds/component`) para incrustar componentes desde el editor de bloques estándar de WordPress con soporte para variables directas y ACF.
- **Top-Tier SEO Manager:** Genera tags SEO, Open Graph, Twitter Cards nativas y marcado JSON-LD enfocado en IA, actuando independientemente o sincronizándose en segundo plano con Yoast SEO o All in One SEO.

### 1.4 Control de Acceso por Roles (RBAC)
EDS permite una gestión granular sobre quién puede acceder a qué partes de sus herramientas integrando **Capabilities (Capacidades) Nativas de WordPress**:
- `eds_manage_options`: Acceso de "Administrador" al plugin (Ajustes Globales, Tracking, API, RBAC).
- `eds_manage_templates`: Permiso de visualización y edición en la galería de Bloques y Templates.
- `eds_create_pages`: Permiso exclusivo para utilizar el generador programático de páginas y sobreescribir instancias generadas.

Por defecto, tras la activación del plugin, **todos los roles de WordPress presentes (autores, editores, etc.) reciben automáticamente todas estas capacidades, a excepción de 'suscriptores' y 'clientes'.** Puedes personalizar esto libremente mediante la interfaz de `Access Control` en las opciones integradas o vía REST API.

---

## 2. Documentación Técnica

### 2.1 Pipeline de Creación de Páginas
El proceso de construir o actualizar páginas se compone de un flujo estricto de **10 pasos** gestionado por el `EDS_Page_Creator`:

1. **Validación de Schema:** Se cotejan las variables recibidas frente a las reglas definidas en `schema.json`.
2. **Aplicación de Defaults:** Se rellenan campos faltantes con valores por defecto y se sanitizan los tipos estrictos.
3. **Manejo de Medios (Media Builder):** Evaluación y subida a la Media Library de recursos gráficos enviados como base64 o URLs remotas.
4. **Carga del Payload:** Lectura del archivo `.json` exportado desde Elementor original.
5. **Evaluación de Condicionales (`Conditional Engine`):** Busca claves `"__condition"` para eliminar nodos Elementor que no cumplen condiciones (`==`, `!=`, `<`, `>`, o booleanas) antes del render final.
6. **Procesamiento de Variables (`Variable Engine`):** Remplazo de placeholders `{{ruta.variable}}`.
7. **Resolución de Repetidores:** Bucle dinámico por `{{__repeat:path:subtpl}}` para clonar elementos y clonar widgets por iteración. Generador automático con `{{_generate_id}}`.
8. **Inyección de Estilos (`Style Injector`):** Integración especial a nivel estilo, configuraciones personalizadas y layout.
9. **Creación/Actualización en Base de Datos de WP:** Vinculación al CTP `page` y escritura del mega payload en la DB para Elementor, además de rastreo en tabla propia `wp_eds_pages`.
10. **Limpieza de Caché Elementor:** Depuración del CSS de Elementor para autogenerar visualización de los nuevos estilos.

### 2.2 Sistema de Variables y Condicionales (Sintaxis)
EDS escaneará todo el objeto de un Componente o un Template en búsqueda de las implementaciones:

- **Básico:** `{{hero.headline}}`
- **Condicionales:** `"__condition": "{{video.habilitado}} == true"` (el widget entero desaparece si la sentencia es falsa).
- **Repetidores:** `"{{__repeat:features.items:feature_item_template}}"` (donde el subtpl es definido paralelamente).
- **Auto IDs:** `{{_generate_id}}` (útil para generar ID's hex en repetidores).
- **Integración Gutenberg -> ACF:** `{{acf:nombre_del_campo}}` inyectable vía Gutenberg para renderizar la salida.

### 2.3 Registro de Bloques (Block Registry)
El plugin escanea la carpeta `/blocks/` automáticamente. Para que un bloque sea válido debe tener la carpeta con su ID y dentro:
- `block.json` -> Define `name`, `schema`, y metadata.
- `block.html` ó `block-elementor.json` -> El contenido real. Si es un HTML, EDS lo envuelve dinámicamente en una sección y columna Elementor, detectando familias tipográficas de Google Fonts a inyectar al vuelo.

### 2.4 API REST
Se apoya en *Application Passwords* o integración propia para autorizaciones. Los endpoints operan sobre `TuWeb/wp-json/eds/v1/`:

* `GET /templates` - Lista las plantillas del repositorio local.
* `GET /templates/{id}/schema` - Devuelve JSON Schema para formularios.
* `GET /blocks` - Lista componentes/bloques registrados.
* `GET /settings/rbac` - (Administradores) Devuelve la configuración y lista completa de roles y permisos del sitio asignados a EDS.
* `POST /settings/rbac` - (Administradores) Sobreescribe capacidades a los roles existentes.
* `POST /pages` - Genera una página. Recepta Payload: `template_id`, `page_title`, `status`, variables.
* `GET /pages` - Lista instancias EDS con `wp_eds_pages`.
* `PUT /pages/{id}` - Ejecuta un borrado profundo o fusión (*deep merge*) de variables para repintar parcialmente una página sin afectar el resto de sus variables.
* `POST /pages/{id}/duplicate` - Clona una página en específico.
* `DELETE /pages/{id}` - Borrado irreversible y desvinculado oficial.

### 2.5 WP-CLI (Command Line Interface)
Para control administrativo total y automatización por cron o terminal:

**Plantillas:**
* `wp eds templates list` - Listar templates.
* `wp eds templates schema <template_id>` - Mostrar el schema RAW de dicha plantilla.

**Páginas:**
* `wp eds pages create --template=<id> --title=<t> [--set="key=value"] [--variables=<ruta/del/arquivo.json>]` - Genera programáticamente.
* `wp eds pages update <id> --set="variable.path=nuevo_valor"` - Actualiza y compila de ser necesario.
* `wp eds pages list` - Tabla visual de páginas conectadas.
* `wp eds pages duplicate <id> --title="Copia"` - Clonación rápida.
* `wp eds pages export <id>` - Extrae el estado actual del componente transformado en RAW JSON exportable. 
* `wp eds pages delete <id>` - Eliminación definitiva de la máquina e instancia Elementor.

### 2.6 Extensibilidad mediante Hooks
La arquitectura favorece la inyección externa vía WP Hooks:
* `eds_variables_before_process` (Filtro) - Manipular variables entes de que el *Variable Engine* procese.
* `eds_elementor_data_before_save` (Filtro) - Permite enrutar o interceptar la inyección justo antes de pisar el CPT de WP.
* `eds_page_created` / `eds_page_updated` (Acciones) - Excelentes disparadores Webhook.
* `eds_register_blocks` / `eds_register_templates` (Acciones) - Permite a otros plugins colgar librerías de bloques/templates en memoria a la ejecución principal sin mover archivos reales de carpeta.
