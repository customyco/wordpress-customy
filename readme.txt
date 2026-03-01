=== Elementor Design System ===
Contributors: your-username
Tags: elementor, design-system, templates, page-builder, components, variables, programmatic
Requires at least: 6.0
Tested up to: 6.4
Requires PHP: 8.0
Stable tag: 1.0.0
License: Proprietary / Todos los derechos reservados
License URI: none

Create and manage Elementor pages programmatically using templates, variables, and reusable components.

== Description ==

Elementor Design System is a powerful plugin that allows you to create Elementor pages programmatically using templates and variables. Perfect for agencies, developers, and anyone who needs to generate multiple pages with consistent design.

= Features =

* **Template System** - Create reusable templates with variable placeholders for dynamic content
* **Component Library** - Build a library of reusable blocks/components
* **Page Generation** - Generate pages programmatically via REST API or WP-CLI
* **Auto-Propagation** - Changes to templates automatically update all pages using them
* **Multi-Site Sync** - Sync templates and components across multiple WordPress installations
* **Revision History** - Full version control for templates and components
* **API Authentication** - Secure API key authentication with rate limiting
* **Admin UI** - Visual interface for managing templates, components, and pages

= Use Cases =

* Marketing agencies creating landing pages for multiple clients
* E-commerce stores with product page templates
* Real estate websites with property listings
* Multisite networks needing consistent design across sites
* Developers automating page creation via API

= Requirements =

* WordPress 6.0 or higher
* PHP 8.0 or higher
* Elementor 3.18.0 or higher

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/elementor-design-system/`
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Ensure Elementor is installed and activated
4. Navigate to 'Design System' in the admin menu to get started

== Frequently Asked Questions ==

= Does this require Elementor? =

Yes, this plugin requires Elementor 3.18.0 or higher to be installed and active.

= Can I use this without coding? =

Yes! The admin UI allows you to manage templates, components, and pages without writing code. The REST API is available for advanced users and automation.

= How does the template system work? =

Templates are JSON files that define the structure of an Elementor page. You can add variable placeholders that get replaced with real content when a page is created.

= What is auto-propagation? =

When you update a template or component, all pages created from it are automatically updated with the new changes. This ensures design consistency across your site.

= Is there a revision history? =

Yes! Every time you save a template or component, a revision is saved. You can view and restore previous versions at any time.

= Can I sync across multiple sites? =

Yes, the Remote Sync feature allows you to push templates and components to other WordPress installations running this plugin.

== Screenshots ==

1. Dashboard overview showing templates, components, and pages
2. Template editor with variable schema definition
3. Component library with categories
4. Page creation interface with variable inputs
5. Revision history browser

== Changelog ==

= 1.0.0 =
* Initial release
* Template system with variable placeholders
* Component/block library with categories
* REST API for programmatic page creation
* Admin UI for managing templates and components
* Multi-site sync functionality
* Revision history for templates and components
* API key authentication with rate limiting
* Automatic propagation of template changes to pages

== Upgrade Notice ==

= 1.0.0 =
Initial release. Welcome to Elementor Design System!

== Security ==

This plugin follows WordPress security best practices:

* All database queries use prepared statements
* Input sanitization on all user data
* Output escaping where needed
* Nonce verification for admin actions
* Capability checks on all operations
* Rate limiting on API endpoints
* Path traversal protection on file operations

== Privacy ==

This plugin does not collect any personal data. It stores:
* API keys (hashed) for authentication
* Template and component data
* Page metadata linking pages to templates

All data is stored locally on your WordPress installation.
