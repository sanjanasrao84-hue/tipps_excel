<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Settings: the video provider of the site, and the Gumlet account.
 *
 * @package    filter_gumlet
 * @copyright  2026
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

if ($ADMIN->fulltree) {
    $settings->add(new \filter_gumlet\admin\connection_status());

    $vdocipher = new moodle_url('/admin/settings.php', ['section' => 'filtersettingvdocipher']);
    $settings->add(new admin_setting_configselect('filter_gumlet/provider',
        get_string('provider', 'filter_gumlet'),
        get_string('provider_desc', 'filter_gumlet', $vdocipher->out()), 'vdocipher', [
            'vdocipher' => get_string('provider_vdocipher', 'filter_gumlet'),
            'gumlet' => get_string('provider_gumlet', 'filter_gumlet'),
        ]));

    $gumletsettings = [];
    if (\filter_gumlet\api::is_shared()) {
        // The server's operator set the shared account up in config-local.php. The tenant's admin must not see or
        // change it: with the account's key and another workspace ID they would reach another tenant's videos.
        $settings->add(new admin_setting_description('filter_gumlet/shared',
            get_string('shared', 'filter_gumlet'), get_string('shared_desc', 'filter_gumlet')));
    } else {
        foreach (\filter_gumlet\api::CREDENTIALS as $name) {
            $setting = in_array($name, \filter_gumlet\api::SECRETS, true)
                ? new admin_setting_encryptedpassword("filter_gumlet/$name", get_string($name, 'filter_gumlet'),
                    get_string($name . '_desc', 'filter_gumlet'))
                : new admin_setting_configtext("filter_gumlet/$name", get_string($name, 'filter_gumlet'),
                    get_string($name . '_desc', 'filter_gumlet'), '', PARAM_ALPHANUMEXT);
            $setting->set_updatedcallback('\filter_gumlet\api::purge_cache');
            $gumletsettings[] = $setting;
        }
    }
    $gumletsettings[] = new admin_setting_configcheckbox('filter_gumlet/drm',
        get_string('drm', 'filter_gumlet'), get_string('drm_desc', 'filter_gumlet'), 0);
    $gumletsettings[] = new admin_setting_configtext('filter_gumlet/watermark',
        get_string('watermark', 'filter_gumlet'), get_string('watermark_desc', 'filter_gumlet'),
        '{name},{email}', PARAM_TEXT, 60);
    $gumletsettings[] = new admin_setting_configduration('filter_gumlet/linklifetime',
        get_string('linklifetime', 'filter_gumlet'), get_string('linklifetime_desc', 'filter_gumlet'), 4 * HOURSECS);

    foreach ($gumletsettings as $setting) {
        $settings->add($setting);
        $settings->hide_if('filter_gumlet/' . $setting->name, 'filter_gumlet/provider', 'neq', 'gumlet');
    }
}
