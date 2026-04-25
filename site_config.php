<?php
// Ensure database setup
@include_once 'setup_settings_db.php';

if (!isset($conn)) {
    include 'db.php';
}

$default_settings = [
    // Site Information
    'website_name' => 'Community Bar & Cafe',
    'logo_path' => '',
    'footer_tagline' => 'Your All-Day Hangout',
    'font_family' => 'system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif',
    
    // Hero Section
    'hero_title' => 'Your All-Day Hangout',
    'hero_subtitle' => 'Welcome to Community Bar & Café, where every hour is happy hour! Whether you are craving breakfast, lunch, dinner, or late-night snacks, we have you covered.',
    'hero_button_text' => 'Explore Our Menu',
    'hero_button_link' => 'Menu.php',
    'hero_image' => 'graphics/Hero-Image.jpg',
    
    // About Page
    'about_title' => 'About us',
    'about_description' => 'We are a local food and beverage establishment located in Binangonan, Rizal. Community Bar & Café is known as a welcoming hangout spot that serves as a social hub for students, professionals, and residents. The café promotes a friendly and inclusive atmosphere where customers can relax, share stories, and enjoy quality drinks and food at any time of day.',
    'about_image' => 'graphics/cafe.jpg',
    
    // Visit Us Page
    'visit_title' => 'Visit us!',
    'visit_address' => '108 Baltazar St. Layunan, Binangonan Rizal',
    'visit_maps_link' => 'https://maps.app.goo.gl/Ky1SazHieiFirQP48',
    'visit_images' => 'graphics/food_1.jpg,graphics/food.jpg',
    
    // Contact Page
    'contact_title' => 'Contact Us',
    'contact_phone' => '0992 419 0883',
    'contact_email' => 'thestockmarketph@gmail.com',
    'contact_description' => 'Your feedback, inquiries, and reservations mean a lot to us.',
    'inquiry_form_title' => 'Inquiry Form',
    'inquiry_form_subtitle' => 'For general questions and feedback',
    'reservation_form_title' => 'Reservation Form',
    'reservation_form_subtitle' => 'Book your hangout spot with us',
    
    // Brand Colors (primary palette)
    'primary_color' => '#00723B',
    'background_color' => '#f3f8f2',
    
    // Text & UI
    'text_color' => '#333',
    'muted_text' => '#556',
    'button_text' => '#ffffff',
    'logo_text_color' => '#ffffff',
    'footer_text_color' => '#333',
    
    // Surfaces & Forms
    'surface_color' => '#ffffff',
    'surface_variant' => '#f6fff5',
    'surface_image_bg' => '#e8f1e8',
    'border_color' => '#d5f0d1',
    'focus_input_bg' => '#f9fff8',
    
    // States & Components
    'button_hover_color' => '#005a2d',
    'disabled_bg' => '#8fae93',
    'error_text' => '#7d2f28',
    'error_bg' => '#FFE5E5',
];

// Load settings from database
$settings = $default_settings;
$result = $conn->query("SELECT setting_key, setting_value FROM site_settings");

if ($result) {
    $db_settings = [];
    while ($row = $result->fetch_assoc()) {
        $db_settings[$row['setting_key']] = $row['setting_value'];
    }
    $settings = array_merge($default_settings, $db_settings);
} else {
    // If table doesn't exist yet, initialize with defaults
    foreach ($default_settings as $key => $value) {
        $stmt = $conn->prepare("INSERT IGNORE INTO site_settings (setting_key, setting_value) VALUES (?, ?)");
        $stmt->bind_param("ss", $key, $value);
        @$stmt->execute();
        $stmt->close();
    }
}

$site_css_values = [
    // Brand Colors
    '--primary-color' => $settings['primary_color'],
    '--background-color' => $settings['background_color'],
    
    // Text & UI
    '--text-color' => $settings['text_color'],
    '--muted-text' => $settings['muted_text'],
    '--button-text' => $settings['button_text'],
    '--logo-text-color' => $settings['logo_text_color'],
    '--footer-text-color' => $settings['footer_text_color'],
    
    // Surfaces & Forms
    '--surface-color' => $settings['surface_color'],
    '--surface-variant' => $settings['surface_variant'],
    '--surface-image-bg' => $settings['surface_image_bg'],
    '--border-color' => $settings['border_color'],
    '--focus-input-bg' => $settings['focus_input_bg'],
    
    // States & Components
    '--button-bg' => $settings['primary_color'],
    '--button-hover-bg' => $settings['button_hover_color'],
    '--disabled-bg' => $settings['disabled_bg'],
    '--error-text' => $settings['error_text'],
    '--error-bg' => $settings['error_bg'],
    '--success-bg' => 'rgba(19, 148, 78, 0.12)',
    '--success-text' => $settings['text_color'],
    
    // Branding
    '--logo-bg' => $settings['primary_color'],
    // Font
    '--body-font' => $settings['font_family'],
];

$site_css = ":root {\n";
foreach ($site_css_values as $property => $value) {
    $site_css .= "  {$property}: {$value};\n";
}
$site_css .= "}\n";

function save_site_settings(array $data) {
    global $conn;
    foreach ($data as $key => $value) {
        $stmt = $conn->prepare("INSERT INTO site_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        $stmt->bind_param("ss", $key, $value);
        $stmt->execute();
        $stmt->close();
    }
    return true;
}

function get_default_settings() {
    global $default_settings;
    // Prefer a PHP defaults file (returns an array) for atomic overwrites
    $php_file = __DIR__ . DIRECTORY_SEPARATOR . 'site_settings_defaults.php';
    if (is_readable($php_file)) {
        $data = @include $php_file;
        if (is_array($data)) {
            return array_merge($default_settings, $data);
        }
    }

    // Fallback to JSON file for backwards compatibility
    $json_file = __DIR__ . DIRECTORY_SEPARATOR . 'site_settings.json';
    if (is_readable($json_file)) {
        $contents = @file_get_contents($json_file);
        if ($contents !== false) {
            $data = json_decode($contents, true);
            if (is_array($data)) {
                return array_merge($default_settings, $data);
            }
        }
    }

    return $default_settings;
}

function save_preset($preset_id, $preset_name, $settings_data) {
    global $conn;
    if ($preset_id === null || $preset_id === '') {
        // Create new preset
        $json_data = json_encode($settings_data);
        $stmt = $conn->prepare("INSERT INTO site_presets (preset_name, settings_data) VALUES (?, ?)");
        $stmt->bind_param("ss", $preset_name, $json_data);
        try {
            $result = $stmt->execute();
            $stmt->close();
            return $result;
        } catch (mysqli_sql_exception $ex) {
            // Fallback for schemas where preset_id has no default/auto_increment
            // Compute a new id and insert explicitly
            $stmt->close();
            $nid = 0;
            $r = $conn->query("SELECT COALESCE(MAX(preset_id),0)+1 AS nid FROM site_presets");
            if ($r) {
                $row = $r->fetch_assoc();
                $nid = intval($row['nid']);
                $r->free();
            } else {
                // If table doesn't exist or query failed, rethrow
                throw $ex;
            }

            $stmt2 = $conn->prepare("INSERT INTO site_presets (preset_id, preset_name, settings_data) VALUES (?, ?, ?)");
            if ($stmt2) {
                $stmt2->bind_param("iss", $nid, $preset_name, $json_data);
                $res2 = $stmt2->execute();
                $stmt2->close();
                return $res2;
            }
            // If we couldn't prepare statement, rethrow original
            throw $ex;
        }
    } else {
        // Update existing preset
        $preset_id = intval($preset_id);
        if ($preset_id < 1) {
            return false;
        }
        $json_data = json_encode($settings_data);
        $stmt = $conn->prepare("UPDATE site_presets SET preset_name = ?, settings_data = ? WHERE preset_id = ?");
        $stmt->bind_param("ssi", $preset_name, $json_data, $preset_id);
        $result = $stmt->execute();
        $stmt->close();
        return $result;
    }
}

function load_preset($preset_id) {
    global $conn;
    $preset_id = intval($preset_id);
    if ($preset_id < 1) {
        return null;
    }
    $stmt = $conn->prepare("SELECT preset_name, settings_data FROM site_presets WHERE preset_id = ?");
    $stmt->bind_param("i", $preset_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $stmt->close();
    
    if ($row) {
        return [
            'name' => $row['preset_name'],
            'settings' => json_decode($row['settings_data'], true)
        ];
    }
    return null;
}

function get_all_presets() {
    global $conn;
    $presets = [];
    $stmt = $conn->prepare("SELECT preset_id, preset_name FROM site_presets ORDER BY preset_id ASC");
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $presets[$row['preset_id']] = $row['preset_name'];
    }
    $stmt->close();
    return $presets;
}

function delete_preset($preset_id) {
    global $conn;
    $preset_id = intval($preset_id);
    if ($preset_id < 1) {
        return false;
    }
    $stmt = $conn->prepare("DELETE FROM site_presets WHERE preset_id = ?");
    $stmt->bind_param("i", $preset_id);
    $result = $stmt->execute();
    $stmt->close();
    return $result;
}
?>