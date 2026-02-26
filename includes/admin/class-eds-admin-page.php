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

    wp_enqueue_media();
    wp_enqueue_style('eds-admin', $plugin_url . 'assets/admin/css/eds-admin-v2.css', [], time());
    wp_enqueue_script('eds-admin', $plugin_url . 'assets/admin/js/eds-admin-v2.js', [], time(), true);

    wp_localize_script('eds-admin', 'edsData', [
      'api' => esc_url_raw(rest_url('eds/v1')),
      'nonce' => wp_create_nonce('wp_rest'),
      'adm' => admin_url()
    ]);
  }

  public function register_menu(): void
  {
    add_menu_page('Design System', 'Design System', 'edit_pages', 'eds-design-system', [$this, 'render_page'], 'dashicons-layout', 58);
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
          <button class="nav-item active" data-v="dashboard" onclick="EDS.nav(this)"><span class="nav-ico">🏠</span>
            Dashboard</button>
          <button class="nav-item" data-v="blocks" onclick="EDS.nav(this)"><span class="nav-ico">🧩</span>
            Componentes</button>
          <button class="nav-item" data-v="templates" onclick="EDS.nav(this)"><span class="nav-ico">🎨</span>
            Templates</button>
          <button class="nav-item" data-v="pages" onclick="EDS.nav(this)"><span class="nav-ico">📄</span> Páginas</button>
          <button class="nav-item" data-v="tokens" onclick="EDS.nav(this)"><span class="nav-ico">✨</span> Diseño</button>
          <button class="nav-item" data-v="tracking" onclick="EDS.nav(this)"><span class="nav-ico">📊</span>
            Tracking</button>
          <button class="nav-item" data-v="api" onclick="EDS.nav(this)"><span class="nav-ico">🔗</span> API</button>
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
