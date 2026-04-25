<?php
session_start();
if (!isset($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit();
}

include 'db.php';
include 'site_config.php';

$errors = [];
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_settings'])) {
    $updated = $settings;
    
    // Site Information
    $updated['website_name'] = trim($_POST['website_name'] ?? $settings['website_name']);
    $updated['logo_path'] = trim($_POST['logo_path'] ?? $settings['logo_path']);
    $updated['footer_tagline'] = trim($_POST['footer_tagline'] ?? $settings['footer_tagline']);
    $updated['font_family'] = trim($_POST['font_family'] ?? $settings['font_family']);
    
    // Hero Section
    $updated['hero_title'] = trim($_POST['hero_title'] ?? $settings['hero_title']);
    $updated['hero_subtitle'] = trim($_POST['hero_subtitle'] ?? $settings['hero_subtitle']);
    $updated['hero_button_text'] = trim($_POST['hero_button_text'] ?? $settings['hero_button_text']);
    $updated['hero_button_link'] = trim($_POST['hero_button_link'] ?? $settings['hero_button_link']);
    $updated['hero_image'] = trim($_POST['hero_image'] ?? $settings['hero_image']);
    
    // About Page
    $updated['about_title'] = trim($_POST['about_title'] ?? $settings['about_title']);
    $updated['about_description'] = trim($_POST['about_description'] ?? $settings['about_description']);
    $updated['about_image'] = trim($_POST['about_image'] ?? $settings['about_image']);
    
    // Visit Us Page
    $updated['visit_title'] = trim($_POST['visit_title'] ?? $settings['visit_title']);
    $updated['visit_address'] = trim($_POST['visit_address'] ?? $settings['visit_address']);
    $updated['visit_maps_link'] = trim($_POST['visit_maps_link'] ?? $settings['visit_maps_link']);
    $updated['visit_images'] = trim($_POST['visit_images'] ?? $settings['visit_images']);
    
    // Contact Page
    $updated['contact_title'] = trim($_POST['contact_title'] ?? $settings['contact_title']);
    $updated['contact_phone'] = trim($_POST['contact_phone'] ?? $settings['contact_phone']);
    $updated['contact_email'] = trim($_POST['contact_email'] ?? $settings['contact_email']);
    $updated['contact_description'] = trim($_POST['contact_description'] ?? $settings['contact_description']);
    $updated['inquiry_form_title'] = trim($_POST['inquiry_form_title'] ?? $settings['inquiry_form_title']);
    $updated['inquiry_form_subtitle'] = trim($_POST['inquiry_form_subtitle'] ?? $settings['inquiry_form_subtitle']);
    $updated['reservation_form_title'] = trim($_POST['reservation_form_title'] ?? $settings['reservation_form_title']);
    $updated['reservation_form_subtitle'] = trim($_POST['reservation_form_subtitle'] ?? $settings['reservation_form_subtitle']);
    
    // Colors
    $updated['primary_color'] = trim($_POST['primary_color'] ?? $settings['primary_color']);
    $updated['background_color'] = trim($_POST['background_color'] ?? $settings['background_color']);
    $updated['text_color'] = trim($_POST['text_color'] ?? $settings['text_color']);
    $updated['muted_text'] = trim($_POST['muted_text'] ?? $settings['muted_text']);
    $updated['button_text'] = trim($_POST['button_text'] ?? $settings['button_text']);
    $updated['surface_color'] = trim($_POST['surface_color'] ?? $settings['surface_color']);
    $updated['surface_variant'] = trim($_POST['surface_variant'] ?? $settings['surface_variant']);
    $updated['surface_image_bg'] = trim($_POST['surface_image_bg'] ?? $settings['surface_image_bg']);
    $updated['border_color'] = trim($_POST['border_color'] ?? $settings['border_color']);
    $updated['focus_input_bg'] = trim($_POST['focus_input_bg'] ?? $settings['focus_input_bg']);
    $updated['button_hover_color'] = trim($_POST['button_hover_color'] ?? $settings['button_hover_color']);
    $updated['disabled_bg'] = trim($_POST['disabled_bg'] ?? $settings['disabled_bg']);
    $updated['error_text'] = trim($_POST['error_text'] ?? $settings['error_text']);
    $updated['error_bg'] = trim($_POST['error_bg'] ?? $settings['error_bg']);
    $updated['logo_text_color'] = trim($_POST['logo_text_color'] ?? $settings['logo_text_color']);
    $updated['footer_text_color'] = trim($_POST['footer_text_color'] ?? $settings['footer_text_color']);

    if ($updated['website_name'] === '' && $updated['logo_path'] === '') {
        $errors[] = 'Either website name or logo path must be provided.';
    }
    if ($updated['hero_title'] === '') {
        $errors[] = 'Hero title is required.';
    }
    if (empty($errors)) {
        save_site_settings($updated);
        $settings = $updated;
        $success = 'Site settings saved successfully!';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reset_to_default'])) {
    $defaults = get_default_settings();
    save_site_settings($defaults);
    $settings = $defaults;
    $success = 'Settings reset to defaults successfully!';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_preset'])) {
    $preset_id = trim($_POST['preset_id'] ?? '');
    $preset_name = trim($_POST['preset_name'] ?? 'Unnamed Preset');
    
    // preset_id can be empty for new presets, or a number for existing ones
    if ($preset_id !== '' && intval($preset_id) < 1) {
      $errors[] = 'Invalid preset ID.';
    } else {
      $final_preset_id = ($preset_id === '' || $preset_id === null) ? null : intval($preset_id);
      $save_as_default = isset($_POST['save_as_default']) && $_POST['save_as_default'] == '1';

      // Build settings from form values (so presets/defaults reflect current form, even if not saved)
      $form_settings = $settings;
      if (isset($default_settings) && is_array($default_settings)) {
        foreach ($default_settings as $k => $v) {
          $form_settings[$k] = trim($_POST[$k] ?? $form_settings[$k]);
        }
      }

      if ($save_as_default) {
        // Do NOT save preset to DB when saving as default. Instead overwrite a PHP defaults file.
        $php_file = __DIR__ . DIRECTORY_SEPARATOR . 'site_settings_defaults.php';
        $export = var_export($form_settings, true);
        $php_content = "<?php\n// Auto-generated site defaults. Do not edit by hand.\nreturn " . $export . ";\n";
        $written = @file_put_contents($php_file, $php_content, LOCK_EX);
        if ($written === false) {
          $errors[] = 'Preset saved but failed to write PHP defaults file (check file permissions).';
        } else {
          $action = ($preset_id === '' || $preset_id === null) ? 'created' : 'updated';
          $success = "Preset $action and site defaults updated successfully!";
        }
      } else {
        // Normal preset save to DB
        if (save_preset($final_preset_id, $preset_name, $form_settings)) {
          $action = ($preset_id === '' || $preset_id === null) ? 'created' : 'updated';
          $success = "Preset $action successfully!";
        } else {
          $errors[] = "Failed to save preset.";
        }
      }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['load_preset'])) {
    $preset_id = intval($_POST['preset_id'] ?? 0);
    
    if ($preset_id < 1) {
        $errors[] = 'Invalid preset selected.';
    } else {
        $preset = load_preset($preset_id);
        if ($preset && !empty($preset['settings'])) {
            save_site_settings($preset['settings']);
            $settings = array_merge($settings, $preset['settings']);
            $success = "Loaded {$preset['name']} successfully!";
        } else {
            $errors[] = 'Preset is empty. Save current settings to this preset first.';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_preset'])) {
    $preset_id = intval($_POST['preset_id'] ?? 0);
    
    if ($preset_id < 1) {
        $errors[] = 'Invalid preset selected.';
    } else {
        if (delete_preset($preset_id)) {
            $success = 'Preset deleted successfully!';
        } else {
            $errors[] = 'Failed to delete preset.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8" />
    <meta name="viewport" content="width=device-width,initial-scale=1" />
    <title>Site Settings - <?= htmlspecialchars($settings['website_name']) ?></title>
    <link rel="stylesheet" href="common.css">
    <?php if (isset($site_css)): ?><style><?= $site_css ?></style><?php endif; ?>
</head>
<body class="admin-page admin-wide">
  <header>
    <div class="Logo">
      <?php if (!empty($settings['logo_path'])): ?>
        <img src="<?= htmlspecialchars($settings['logo_path']) ?>" alt="<?= htmlspecialchars($settings['website_name']) ?> Logo">
      <?php endif; ?>
      <h1><?= htmlspecialchars($settings['website_name']) ?></h1>
    </div>
    <nav class="navbar">
      <ul>
        <li><a href="index.html">Home</a></li>
        <li><a href="Menu.php">Menu</a></li>
        <li><a href="admin.php">Admin</a></li>
        <li><a href="site_settings.php" class="active">Site Settings</a></li>
      </ul>
    </nav>
    <div class="header-actions">
      <a href="admin.php" class="login-btn">Back to Admin</a>
      <a href="logout.php" class="login-btn">Logout</a>
    </div>
  </header>

  <main class="admin-container">
    <?php if ($success): ?>
      <div class="message-box message-success"><?= htmlspecialchars($success) ?></div>
    <?php endif; ?>
    <?php if (!empty($errors)): ?>
      <div class="message-box message-error">
        <?php foreach ($errors as $error): ?>
          <p><?= htmlspecialchars($error) ?></p>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <section class="admin-panel">
      <h2>Manage Site Settings</h2>
      
      <form method="POST" id="settings-form" class="settings-form">
        <!-- Site Information Section -->
        <div class="settings-section-wrapper">
          <h3 class="section-toggle" onclick="toggleSection(this)">Site Information</h3>
          <div class="settings-content settings-section">
            <div class="settings-info">Core website information and branding</div>
            <label><span>Website Name</span><input type="text" name="website_name" value="<?= htmlspecialchars($settings['website_name']) ?>"></label>
            <label><span>Logo Path</span><input type="text" name="logo_path" value="<?= htmlspecialchars($settings['logo_path']) ?>" placeholder="upload/logo.png"></label>
            <label><span>Footer Tagline</span><input type="text" name="footer_tagline" value="<?= htmlspecialchars($settings['footer_tagline']) ?>"></label>
            <label><span>Font Family</span><input type="text" name="font_family" value="<?= htmlspecialchars($settings['font_family']) ?>"></label>
          </div>
        </div>

        <!-- Hero Section -->
        <div class="settings-section-wrapper">
          <h3 class="section-toggle" onclick="toggleSection(this)">Hero Section</h3>
          <div class="settings-content settings-section">
            <div class="settings-info">Homepage hero section content</div>
            <label><span>Hero Title</span><input type="text" name="hero_title" value="<?= htmlspecialchars($settings['hero_title']) ?>"></label>
            <label><span>Hero Image Path</span><input type="text" name="hero_image" value="<?= htmlspecialchars($settings['hero_image']) ?>" placeholder="graphics/Hero-Image.jpg"></label>
            <label class="col-span-2"><span>Hero Subtitle</span><textarea name="hero_subtitle"><?= htmlspecialchars($settings['hero_subtitle']) ?></textarea></label>
            <label><span>Button Text</span><input type="text" name="hero_button_text" value="<?= htmlspecialchars($settings['hero_button_text']) ?>"></label>
            <label><span>Button Link</span><input type="text" name="hero_button_link" value="<?= htmlspecialchars($settings['hero_button_link']) ?>"></label>
          </div>
        </div>

        <!-- About Page Section -->
        <div class="settings-section-wrapper">
          <h3 class="section-toggle" onclick="toggleSection(this)">About Page</h3>
          <div class="settings-content settings-section">
            <div class="settings-info">About page content</div>
            <label><span>About Title</span><input type="text" name="about_title" value="<?= htmlspecialchars($settings['about_title']) ?>"></label>
            <label><span>About Image Path</span><input type="text" name="about_image" value="<?= htmlspecialchars($settings['about_image']) ?>" placeholder="graphics/cafe.jpg"></label>
            <label class="col-span-2"><span>About Description</span><textarea name="about_description"><?= htmlspecialchars($settings['about_description']) ?></textarea></label>
          </div>
        </div>

        <!-- Visit Us Page Section -->
        <div class="settings-section-wrapper">
          <h3 class="section-toggle" onclick="toggleSection(this)">Visit Us Page</h3>
          <div class="settings-content settings-section">
            <div class="settings-info">Visit Us page content</div>
            <label><span>Visit Title</span><input type="text" name="visit_title" value="<?= htmlspecialchars($settings['visit_title']) ?>"></label>
            <label><span>Address</span><input type="text" name="visit_address" value="<?= htmlspecialchars($settings['visit_address']) ?>"></label>
            <label><span>Google Maps Link</span><input type="text" name="visit_maps_link" value="<?= htmlspecialchars($settings['visit_maps_link']) ?>"></label>
            <label class="col-span-2"><span>Visit Images (comma-separated)</span><input type="text" name="visit_images" value="<?= htmlspecialchars($settings['visit_images']) ?>" placeholder="graphics/food_1.jpg,graphics/food.jpg"></label>
          </div>
        </div>

        <!-- Contact Page Section -->
        <div class="settings-section-wrapper">
          <h3 class="section-toggle" onclick="toggleSection(this)">Contact Page</h3>
          <div class="settings-content settings-section">
            <div class="settings-info">Contact page content</div>
            <label><span>Contact Title</span><input type="text" name="contact_title" value="<?= htmlspecialchars($settings['contact_title']) ?>"></label>
            <label><span>Phone Number</span><input type="text" name="contact_phone" value="<?= htmlspecialchars($settings['contact_phone']) ?>"></label>
            <label><span>Email Address</span><input type="email" name="contact_email" value="<?= htmlspecialchars($settings['contact_email']) ?>"></label>
            <label class="col-span-2"><span>Contact Description</span><textarea name="contact_description"><?= htmlspecialchars($settings['contact_description']) ?></textarea></label>
            <label><span>Inquiry Form Title</span><input type="text" name="inquiry_form_title" value="<?= htmlspecialchars($settings['inquiry_form_title']) ?>"></label>
            <label><span>Inquiry Form Subtitle</span><input type="text" name="inquiry_form_subtitle" value="<?= htmlspecialchars($settings['inquiry_form_subtitle']) ?>"></label>
            <label><span>Reservation Form Title</span><input type="text" name="reservation_form_title" value="<?= htmlspecialchars($settings['reservation_form_title']) ?>"></label>
            <label><span>Reservation Form Subtitle</span><input type="text" name="reservation_form_subtitle" value="<?= htmlspecialchars($settings['reservation_form_subtitle']) ?>"></label>
          </div>
        </div>

        <!-- Colors Section -->
        <div class="settings-section-wrapper">
          <h3 class="section-toggle" onclick="toggleSection(this)">Colors</h3>
          <div class="settings-content settings-section">
            <div class="settings-info">Customize the site's color scheme. Changes apply site-wide.</div>
            
            <h4>Brand Colors</h4>
            <label><span>Primary Color</span><input type="color" name="primary_color" value="<?= htmlspecialchars($settings['primary_color']) ?>"></label>
            <label><span>Background Color</span><input type="color" name="background_color" value="<?= htmlspecialchars($settings['background_color']) ?>"></label>
            
            <h4>Text & UI</h4>
            <label><span>Text Color</span><input type="color" name="text_color" value="<?= htmlspecialchars($settings['text_color']) ?>"></label>
            <label><span>Muted Text Color</span><input type="color" name="muted_text" value="<?= htmlspecialchars($settings['muted_text']) ?>"></label>
            <label><span>Button Text Color</span><input type="color" name="button_text" value="<?= htmlspecialchars($settings['button_text']) ?>"></label>
            <label><span>Logo Text Color</span><input type="color" name="logo_text_color" value="<?= htmlspecialchars($settings['logo_text_color']) ?>"></label>
            <label><span>Footer Text Color</span><input type="color" name="footer_text_color" value="<?= htmlspecialchars($settings['footer_text_color']) ?>"></label>
            
            <h4>Surfaces & Forms</h4>
            <label><span>Surface Color</span><input type="color" name="surface_color" value="<?= htmlspecialchars($settings['surface_color']) ?>"></label>
            <label><span>Surface Variant</span><input type="color" name="surface_variant" value="<?= htmlspecialchars($settings['surface_variant']) ?>"></label>
            <label><span>Surface Image Background</span><input type="color" name="surface_image_bg" value="<?= htmlspecialchars($settings['surface_image_bg']) ?>"></label>
            <label><span>Border Color</span><input type="color" name="border_color" value="<?= htmlspecialchars($settings['border_color']) ?>"></label>
            <label><span>Focus Input Background</span><input type="color" name="focus_input_bg" value="<?= htmlspecialchars($settings['focus_input_bg']) ?>"></label>
            
            <h4>States & Components</h4>
            <label><span>Button Hover Color</span><input type="color" name="button_hover_color" value="<?= htmlspecialchars($settings['button_hover_color']) ?>"></label>
            <label><span>Disabled Background</span><input type="color" name="disabled_bg" value="<?= htmlspecialchars($settings['disabled_bg']) ?>"></label>
            <label><span>Error Text Color</span><input type="color" name="error_text" value="<?= htmlspecialchars($settings['error_text']) ?>"></label>
            <label><span>Error Background Color</span><input type="color" name="error_bg" value="<?= htmlspecialchars($settings['error_bg']) ?>"></label>
          </div>
        </div>

        <div class="settings-actions">
          <button type="submit" name="save_settings">Save Settings</button>
          <button type="reset" class="secondary">Reset Form</button>
        </div>
      </form>

      <!-- Collapsable Presets and Reset Panel -->
      <div class="settings-section-wrapper large">
        <h3 class="section-toggle" onclick="toggleSection(this)">Configuration Management (Presets)</h3>
        <div class="settings-content settings-section">
          <div class="presets-panel">
            <div class="presets-grid">
              <!-- Save to New/Existing Preset -->
              <div class="presets-section">
                <h4>Save Current Configuration</h4>
                <form method="POST" id="preset-form" class="preset-form">
                  <label>
                    <span>Preset Name:</span>
                    <input type="text" name="preset_name" class="preset-name" placeholder="Enter preset name" value="" required>
                  </label>
                  <input type="hidden" name="preset_id" value="">
                  <label class="preset-save-row">
                    <input type="checkbox" name="save_as_default" value="1" id="save_as_default">
                    <span>Save as default (apply site-wide)</span>
                  </label>
                  <button type="submit" name="save_preset" class="btn-preset-save">Create New Preset</button>
                </form>
              </div>

              <!-- Load/Edit/Delete Existing Presets -->
              <div class="presets-section">
                <h4>Saved Presets</h4>
                <div class="preset-list">
                  <?php $all_presets = get_all_presets(); ?>
                  <?php if (empty($all_presets)): ?>
                    <p class="empty-presets-note">No saved presets yet. Create one above!</p>
                  <?php else: ?>
                    <?php foreach ($all_presets as $preset_id => $preset_name): ?>
                      <div class="preset-item">
                        <div class="preset-item-name"><?= htmlspecialchars($preset_name) ?></div>
                        <div class="preset-item-actions">
                          <form method="POST" class="inline-form">
                            <input type="hidden" name="preset_id" value="<?= $preset_id ?>">
                            <button type="submit" name="load_preset" class="btn-preset-load">Load</button>
                          </form>
                          <form method="POST" class="inline-form">
                            <input type="hidden" name="preset_id" value="<?= $preset_id ?>">
                            <button type="submit" name="delete_preset" class="btn-delete" onclick="return confirm('Delete this preset? This cannot be undone.');">Delete</button>
                          </form>
                        </div>
                      </div>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
              </div>

              <!-- Reset to Default -->
              <div class="presets-section">
                <h4>Reset Configuration</h4>
                <form method="POST">
                  <button type="submit" name="reset_to_default" class="btn-reset-default" onclick="return confirm('Reset all settings to factory defaults? This cannot be undone.');">Reset to Default</button>
                  <p class="empty-presets-note">Restores all settings to the factory defaults.</p>
                </form>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  </main>

  <footer>
    <p>&copy; <?= date('Y') ?> <?= htmlspecialchars($settings['website_name']) ?> | <?= htmlspecialchars($settings['footer_tagline']) ?></p>
  </footer>

  <script>
    function toggleSection(header) {
      const content = header.nextElementSibling;
      const isExpanded = content.classList.contains('expanded');
      
      if (isExpanded) {
        content.classList.remove('expanded');
        header.classList.remove('expanded');
      } else {
        content.classList.add('expanded');
        header.classList.add('expanded');
      }
    }

    // Unsaved-change detection before creating a preset
    (function(){
      var initialSettings = <?= json_encode($settings, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_AMP) ?>;

      function getSettingsFormValues() {
        var form = document.getElementById('settings-form');
        var els = form.querySelectorAll('input[name], textarea[name], select[name]');
        var obj = {};
        els.forEach(function(el){
          if (!el.name) return;
          if (el.type === 'checkbox') {
            obj[el.name] = el.checked ? (el.value || '1') : '';
          } else {
            obj[el.name] = el.value;
          }
        });
        return obj;
      }

      function hasUnsavedChanges() {
        var current = getSettingsFormValues();
        for (var k in initialSettings) {
          if (!Object.prototype.hasOwnProperty.call(initialSettings, k)) continue;
          var a = (initialSettings[k] === null ? '' : String(initialSettings[k]));
          var b = (current[k] === null || typeof current[k] === 'undefined') ? '' : String(current[k]);
          if (a !== b) return true;
        }
        return false;
      }

      var presetForm = document.getElementById('preset-form');
      if (presetForm) {
        presetForm.addEventListener('submit', function(e){
          if (hasUnsavedChanges()) {
            var ok = confirm('You have unsaved changes. Make sure to save your changes before creating a preset. Proceed anyway?');
            if (!ok) {
              e.preventDefault();
              return false;
            }
          }
        });
      }
    })();
  </script>
</body>
</html>

