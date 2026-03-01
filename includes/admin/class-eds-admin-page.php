<?php
if (!defined('ABSPATH'))
  exit;

class EDS_Admin_Page
{
  private EDS_Plugin $plugin;
  public function __construct(EDS_Plugin $plugin)
  {
    $this->plugin = $plugin;
    add_action('admin_menu', [$this, 'register_menu']);
    add_action('admin_enqueue_scripts', [$this, 'enqueue_assets']);
  }

  public function enqueue_assets($hook): void
  {
    if ($hook !== 'toplevel_page_eds-design-system') {
      return;
    }
    $plugin_url = plugin_dir_url(dirname(dirname(__DIR__)) . '/elementor-design-system.php');

    $css_path = dirname(dirname(__DIR__)) . '/assets/admin/css/eds-admin-v2.css';
    $js_path = dirname(dirname(__DIR__)) . '/assets/admin/js/eds-admin-v2.js';

    $css_version = file_exists($css_path) ? filemtime($css_path) : EDS_VERSION;
    $js_version = file_exists($js_path) ? filemtime($js_path) : EDS_VERSION;

    wp_enqueue_media();
    wp_enqueue_style('eds-admin', $plugin_url . 'assets/admin/css/eds-admin-v2.css', [], $css_version);
    wp_enqueue_script('eds-admin', $plugin_url . 'assets/admin/js/eds-admin-v2.js', [], $js_version, true);

    wp_localize_script('eds-admin', 'edsData', [
      'api' => esc_url_raw(rest_url('eds/v1')),
      'nonce' => wp_create_nonce('wp_rest'),
      'adm' => admin_url(),
      'can_manage' => current_user_can('eds_manage_options') ? '1' : '0',
      'can_templates' => current_user_can('eds_manage_templates') ? '1' : '0',
      'can_pages' => current_user_can('eds_create_pages') ? '1' : '0'
    ]);
  }

  public function register_menu(): void
  {
    // Any of the 3 capabilities can see the menu page itself.
    $menu_cap = current_user_can('eds_manage_options') ? 'eds_manage_options' : (current_user_can('eds_manage_templates') ? 'eds_manage_templates' : 'eds_create_pages');
    add_menu_page('Design System', 'Design System', $menu_cap, 'eds-design-system', [$this, 'render_page'], 'dashicons-layout', 58);
  }

  public function render_page(): void
  {
    $ver = esc_html(EDS_VERSION);
    ?>


    <div id="eds-note"></div>
    <div id="eds-overlay" onclick="EDS.close()"></div>

    <div id="eds-app">
      <div id="eds-side">
        <div class="eds-brand">
          <div class="eds-brand-logo">⚡</div>
          <div>
            <div class="eds-brand-name">Design System</div>
            <div class="eds-brand-ver">v<?= $ver ?></div>
          </div>
        </div>
        <nav class="eds-nav">
          <?php if (current_user_can('eds_manage_options')): ?>
            <button class="nav-item active" data-v="dashboard" onclick="EDS.nav(this)"><span class="nav-ico">🏠</span>
              Dashboard</button>
          <?php endif; ?>
          <?php if (current_user_can('eds_manage_templates')): ?>
            <button class="nav-item <?php echo !current_user_can('eds_manage_options') ? 'active' : ''; ?>" data-v="blocks"
              onclick="EDS.nav(this)"><span class="nav-ico">🧩</span>
              Componentes</button>
            <button class="nav-item" data-v="templates" onclick="EDS.nav(this)"><span class="nav-ico">🎨</span>
              Templates</button>
          <?php endif; ?>
          <?php if (current_user_can('eds_create_pages')): ?>
            <button
              class="nav-item <?php echo (!current_user_can('eds_manage_options') && !current_user_can('eds_manage_templates')) ? 'active' : ''; ?>"
              data-v="pages" onclick="EDS.nav(this)"><span class="nav-ico">📄</span> Páginas</button>
          <?php endif; ?>
          <?php if (current_user_can('eds_manage_options')): ?>
            <button class="nav-item" data-v="tokens" onclick="EDS.nav(this)"><span class="nav-ico">✨</span> Diseño</button>
            <button class="nav-item" data-v="tracking" onclick="EDS.nav(this)"><span class="nav-ico">📊</span>
              Tracking</button>
            <button class="nav-item" data-v="sync" onclick="EDS.nav(this)"><span class="nav-ico">☁️</span> Sync
              Remoto</button>
            <button class="nav-item" data-v="api" onclick="EDS.nav(this)"><span class="nav-ico">🔗</span> API</button>
            <button class="nav-item" data-v="rbac" onclick="EDS.nav(this)"><span class="nav-ico">🔐</span> Access
              Control</button>
          <?php endif; ?>
        </nav>
      </div>

      <div id="eds-main">
        <div class="topbar">
          <h1 id="eds-title">Dashboard</h1>
          <div id="eds-top-actions"></div>
        </div>
        <div class="pg" id="eds-body"></div>
      </div>
    </div>

    <div id="eds-drawer">
      <div class="dwr-hdr">
        <div style="font-size:18px">⚡</div>
        <h2 id="dwr-title">—</h2>
        <button class="btn btn-sm" style="background:rgba(255,255,255,.12);border-color:transparent;color:#fff"
          onclick="EDS.close()">✕</button>
      </div>
      <div class="dwr-body" id="dwr-body"><!-- filled by JS --></div>
      <div class="dwr-foot" id="dwr-foot"></div>
    </div>


    <?php
  }
}
