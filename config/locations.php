<?php

function unimas_campus_locations(): array {
    return [
        'Residential Colleges (Kolej)' => [
            'Kolej Allamanda',
            'Kolej Allamanda Premium',
            'Kolej Bunga Raya',
            'Kolej Cempaka',
            'Kolej Dahlia',
            'Kolej Sakura',
            'Kolej Tun Ahmad Zaidi',
        ],
        'Faculties' => [
            'Faculty of Applied and Creative Arts',
            'Faculty of Social Sciences and Humanities',
            'Faculty of Education, Language and Communication',
            'Faculty of Computer Science and Information Technology',
            'Faculty of Engineering',
            'Faculty of Resource Science and Technology',
            'Faculty of Built Environment',
            'Faculty of Economics and Business',
            'Faculty of Medicine and Health Sciences',
            'Faculty of Law',
        ],
    ];
}

function unimas_campus_flat_list(): array {
    $flat = [];
    foreach (unimas_campus_locations() as $items) {
        foreach ($items as $loc) {
            $flat[] = $loc;
        }
    }
    return $flat;
}

function render_campus_options(string $selected = '', string $placeholder = 'Select your Kolej or Faculty'): string
{
    $groups   = unimas_campus_locations();
    $flat     = unimas_campus_flat_list();
    $selected = trim($selected);

    $html = '<option value="">' . htmlspecialchars($placeholder, ENT_QUOTES, 'UTF-8') . '</option>' . "\n";

    // Keeps any old saved campus value (like seed data) visible so it doesn't silently disappear
    if ($selected !== '' && !in_array($selected, $flat, true)) {
        $esc = htmlspecialchars($selected, ENT_QUOTES, 'UTF-8');
        $html .= '<option value="' . $esc . '" selected>' . $esc . ' (Saved)</option>' . "\n";
    }

    foreach ($groups as $groupLabel => $locations) {
        $html .= '<optgroup label="' . htmlspecialchars($groupLabel, ENT_QUOTES, 'UTF-8') . '">' . "\n";
        foreach ($locations as $loc) {
            $esc = htmlspecialchars($loc, ENT_QUOTES, 'UTF-8');
            $sel = ($selected === $loc) ? ' selected' : '';
            $html .= '<option value="' . $esc . '"' . $sel . '>' . $esc . '</option>' . "\n";
        }
        $html .= '</optgroup>' . "\n";
    }

    return $html;
}