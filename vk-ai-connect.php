<?php
/**
 * Plugin Name:       VK AI Connect
 * Plugin URI:        https://github.com/vektor-inc/vk-ai-connect
 * Description:       Connect AI tools such as Claude and Codex to your WordPress site so they can edit posts directly.
 * Version:           0.10.0
 * Requires at least: 6.9
 * Requires PHP:      7.4
 * Author:            Vektor,Inc.
 * Author URI:        https://vektor-inc.co.jp
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       vk-ai-connector-core
 *
 * @package vk-ai-connector-core
 */

defined( 'ABSPATH' ) || exit;

if ( is_readable( __DIR__ . '/vendor/autoload_packages.php' ) ) {
	require_once __DIR__ . '/vendor/autoload_packages.php';
	\VektorInc\AiConnectorCore\Core::init();
}
