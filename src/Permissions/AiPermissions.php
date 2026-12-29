<?php
/**
 * ユーザーごとの AI 操作許可。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Permissions;

use VektorInc\AiConnectorCore\Content\PatternAbilities;
use VektorInc\AiConnectorCore\Content\PatternReferences;
use VektorInc\AiConnectorCore\OAuth\OauthConsentText;

/**
 * 操作項目、保存値、道具の認可を管理する。
 *
 * @internal
 */
class AiPermissions {
	/**
	 * 登録済みの操作。
	 *
	 * @var array|null
	 */
	private static $items;

	/**
	 * 登録期間か。
	 *
	 * @var bool
	 */
	private static $registering = false;

	/**
	 * Core の項目を準備し、外部の登録を受け付ける。
	 *
	 * @return void
	 */
	public static function initialize() {
		if ( null !== self::$items || ! did_action( 'init' ) ) {
			return;
		}
		self::$items = array();
		$groups      = array(
			'Posts'      => __( 'Posts', 'vk-ai-connector-core' ),
			'Patterns'   => __( 'Patterns', 'vk-ai-connector-core' ),
			'Terms'      => __( 'Categories and tags', 'vk-ai-connector-core' ),
			'Images'     => __( 'Images', 'vk-ai-connector-core' ),
			'SiteEditor' => __( 'Site editor', 'vk-ai-connector-core' ),
			'Widgets'    => __( 'Widgets', 'vk-ai-connector-core' ),
		);
		foreach ( self::core_items() as $key => $item ) {
			self::store_item(
				$key,
				array_merge(
					$item,
					array(
						'group_label'    => $groups[ $item['group'] ],
						'ability'        => '',
						'default_denied' => false,
					)
				)
			);
		}
		self::$registering = true;
		try {
			do_action( 'vk_ai_connector_core_permissions_init' );
		} finally {
			self::$registering = false;
		}
	}

	/**
	 * 共通の登録一覧を返す。
	 *
	 * @return array 操作項目。
	 */
	public static function items() {
		self::initialize();
		if ( null === self::$items ) {
			return array();
		}
		$items = self::$items;
		foreach ( self::core_items() as $key => $item ) {
			$items[ $key ] = array_merge( $items[ $key ], $item );
		}
		return $items;
	}

	/**
	 * 保存可能なキーの形式を検証する。
	 *
	 * @param mixed $key 項目キー.
	 * @return bool 有効な形式か。
	 */
	public static function valid_key( $key ) {
		return is_string( $key ) && ( array_key_exists( $key, self::core_items() ) || 1 === preg_match( '/^[a-z0-9]+(?:-[a-z0-9]+)*\/[a-z0-9]+(?:-[a-z0-9]+)*$/D', $key ) );
	}

	/**
	 * 登録期間内の外部項目を検証して追加する。
	 *
	 * @param string $key 項目キー.
	 * @param array  $args 項目の定義.
	 * @return true|\WP_Error 登録結果。
	 */
	public static function register_item( $key, $args ) {
		$valid = self::$registering && doing_action( 'vk_ai_connector_core_permissions_init' ) && self::valid_key( $key ) && false !== strpos( $key, '/' ) && 0 !== strpos( $key, 'vk-ai-connector-core/' ) && ! isset( self::$items[ $key ] ) && is_array( $args );
		foreach ( array( 'group', 'group_label', 'label', 'note' ) as $field ) {
			$valid = $valid && isset( $args[ $field ] ) && is_string( $args[ $field ] ) && ( 'note' === $field || '' !== trim( $args[ $field ] ) );
		}
		$valid = $valid && isset( $args['group'] ) && 1 === preg_match( '/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/D', $args['group'] ) && ( ! array_key_exists( 'ability', $args ) || ( is_string( $args['ability'] ) && 1 === preg_match( '/^[a-z0-9-]+\/[a-z0-9-]+$/D', $args['ability'] ) ) ) && ( ! array_key_exists( 'default_denied', $args ) || is_bool( $args['default_denied'] ) );
		if ( $valid ) {
			foreach ( self::$items as $item ) {
				if ( $item['group'] === $args['group'] && $item['group_label'] !== $args['group_label'] ) {
					$valid = false;
				}
			}
		}
		if ( ! $valid ) {
			_doing_it_wrong( __METHOD__, 'Register a unique, valid permission item during vk_ai_connector_core_permissions_init.', '0.5.0' );
			return new \WP_Error( 'vk_ai_connector_core_invalid_permission', __( 'The permission item could not be registered.', 'vk-ai-connector-core' ) );
		}
		self::store_item( $key, $args );
		return true;
	}

	/**
	 * 登録一覧に既定値を補って項目を追加する。
	 *
	 * @param string $key 操作キー.
	 * @param array  $args 検証済みの定義.
	 * @return void
	 */
	private static function store_item( $key, $args ) {
		self::$items[ $key ] = array_merge(
			array(
				'ability'        => '',
				'default_denied' => false,
			),
			$args
		);
	}

	/**
	 * 操作項目を返す。
	 *
	 * @return array<string, array<string, string>> 項目の定義。
	 */
	private static function core_items() {
		return array(
			'draft'                => array(
				'group' => 'Posts',
				'label' => __( 'Create or rewrite drafts', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'live'                 => array(
				'group' => 'Posts',
				'label' => __( 'Rewrite published posts', 'vk-ai-connector-core' ),
				'note'  => __( 'Changes appear on the site immediately. Scheduled and private posts are included.', 'vk-ai-connector-core' ),
			),
			'publish'              => array(
				'group' => 'Posts',
				'label' => __( 'Publish drafts', 'vk-ai-connector-core' ),
				'note'  => __( 'Published posts appear on the site immediately.', 'vk-ai-connector-core' ),
			),
			'trash'                => array(
				'group' => 'Posts',
				'label' => __( 'Move posts to the trash', 'vk-ai-connector-core' ),
				'note'  => __( 'Published posts disappear from the site. Posts in the trash can be restored by a person.', 'vk-ai-connector-core' ),
			),
			'update_pattern'       => array(
				'group' => 'Patterns',
				'label' => __( 'Rewrite patterns', 'vk-ai-connector-core' ),
				'note'  => OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'Changes to synced patterns appear immediately on every page that uses them.', 'vk-ai-connector-core' ),
						/* translators: %s: label of the permission to rewrite published posts. */
						OauthConsentText::vk_ai_connector_core_fill_placeholder( __( 'To rewrite published synced patterns, also turn on "%s".', 'vk-ai-connector-core' ), __( 'Rewrite published posts', 'vk-ai-connector-core' ) ),
					)
				),
			),
			'term_write'           => array(
				'group' => 'Terms',
				'label' => __( 'Create or edit terms', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'term_delete'          => array(
				'group' => 'Terms',
				'label' => __( 'Delete terms', 'vk-ai-connector-core' ),
				'note'  => __( 'This cannot be undone.', 'vk-ai-connector-core' ),
			),
			'image'                => array(
				'group' => 'Images',
				'label' => __( 'Upload images', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'search_media'         => array(
				'group' => 'Images',
				'label' => __( 'Search site images', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'list_templates'       => array(
				'group' => 'SiteEditor',
				'label' => __( 'List templates', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'get_template'         => array(
				'group' => 'SiteEditor',
				'label' => __( 'Get a template', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'update_template'      => array(
				'group' => 'SiteEditor',
				'label' => __( 'Update a template', 'vk-ai-connector-core' ),
				'note'  => __( 'Changes appear on the site immediately.', 'vk-ai-connector-core' ),
			),
			'reset_template'       => array(
				'group' => 'SiteEditor',
				'label' => __( 'Reset a template', 'vk-ai-connector-core' ),
				'note'  => __( 'Customizations and revision history are deleted and the theme file content is restored.', 'vk-ai-connector-core' ) . ' ' . __( 'This cannot be undone.', 'vk-ai-connector-core' ),
			),
			'list_template_parts'  => array(
				'group' => 'SiteEditor',
				'label' => __( 'List template parts', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'get_template_part'    => array(
				'group' => 'SiteEditor',
				'label' => __( 'Get a template part', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'update_template_part' => array(
				'group' => 'SiteEditor',
				'label' => __( 'Update a template part', 'vk-ai-connector-core' ),
				'note'  => __( 'Changes appear on the site immediately.', 'vk-ai-connector-core' ),
			),
			'reset_template_part'  => array(
				'group' => 'SiteEditor',
				'label' => __( 'Reset a template part', 'vk-ai-connector-core' ),
				'note'  => __( 'Customizations and revision history are deleted and the theme file content is restored.', 'vk-ai-connector-core' ) . ' ' . __( 'This cannot be undone.', 'vk-ai-connector-core' ),
			),
			'list_navigation'      => array(
				'group' => 'SiteEditor',
				'label' => __( 'List navigation', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'get_navigation'       => array(
				'group' => 'SiteEditor',
				'label' => __( 'Get a navigation menu', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'update_navigation'    => array(
				'group' => 'SiteEditor',
				'label' => __( 'Update a navigation menu', 'vk-ai-connector-core' ),
				'note'  => __( 'Changes appear on the site immediately.', 'vk-ai-connector-core' ),
			),
			'list_widget_areas'    => array(
				'group' => 'Widgets',
				'label' => __( 'List widget areas', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'get_widget_area'      => array(
				'group' => 'Widgets',
				'label' => __( 'Get the widgets in a widget area', 'vk-ai-connector-core' ),
				'note'  => '',
			),
			'add_widget_blocks'    => array(
				'group' => 'Widgets',
				'label' => __( 'Add blocks to widget areas', 'vk-ai-connector-core' ),
				'note'  => __( 'Changes appear on the site immediately.', 'vk-ai-connector-core' ),
			),
			'update_block_widget'  => array(
				'group' => 'Widgets',
				'label' => __( 'Rewrite block widgets', 'vk-ai-connector-core' ),
				'note'  => OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'Changes appear on the site immediately.', 'vk-ai-connector-core' ),
						__( 'Widgets have no revision history, so rewritten content (text, images, links, and so on) cannot be undone.', 'vk-ai-connector-core' ),
					)
				),
			),
			'delete_widget'        => array(
				'group' => 'Widgets',
				'label' => __( 'Remove widgets from widget areas', 'vk-ai-connector-core' ),
				'note'  => OauthConsentText::vk_ai_connector_core_join_sentences(
					array(
						__( 'Changes appear on the site immediately.', 'vk-ai-connector-core' ),
						__( 'Removed widgets move to Inactive Widgets.', 'vk-ai-connector-core' ),
						__( 'You can restore them under Appearance > Widgets.', 'vk-ai-connector-core' ),
					)
				),
			),
		);
	}

	/**
	 * サイトごとのユーザーメタキーを返す。
	 *
	 * @return string メタキー。
	 */
	public static function meta_key() {
		return 'vk_ai_connector_core_ai_permissions_' . get_current_blog_id();
	}

	/**
	 * 保存値を読み、壊れた値は拒否設定にする。
	 *
	 * @param int $user_id ユーザー ID.
	 * @return array<string, mixed> 設定。
	 */
	public static function get( $user_id ) {
		$key = self::meta_key();
		if ( ! metadata_exists( 'user', $user_id, $key ) ) {
			return array(
				'version' => 1,
				'mode'    => 'all',
				'allowed' => array(),
			);
		}
		$value = get_user_meta( $user_id, $key, true );
		if ( ! is_array( $value ) || ! isset( $value['version'], $value['mode'], $value['allowed'] ) || 1 !== $value['version'] || ! in_array( $value['mode'], array( 'all', 'select' ), true ) || ! is_array( $value['allowed'] ) ) {
			return array(
				'version' => 1,
				'mode'    => 'select',
				'allowed' => array(),
			);
		}
		if ( count( array_filter( $value['allowed'], 'is_string' ) ) !== count( $value['allowed'] ) ) {
			return array(
				'version' => 1,
				'mode'    => 'select',
				'allowed' => array(),
			);
		}
		$value['allowed'] = array_values( array_unique( array_filter( $value['allowed'], array( self::class, 'valid_key' ) ) ) );
		return $value;
	}

	/**
	 * 入力を有効なキー形式に整えて保存する。
	 *
	 * @param int                  $user_id ユーザー ID.
	 * @param string               $mode    モード.
	 * @param array<string, mixed> $allowed 許可する項目.
	 * @return void
	 */
	public static function save( $user_id, $mode, $allowed ) {
		update_user_meta(
			$user_id,
			self::meta_key(),
			array(
				'version' => 1,
				'mode'    => 'all' === $mode ? 'all' : 'select',
				'allowed' => array_values( array_unique( array_filter( $allowed, array( self::class, 'valid_key' ) ) ) ),
			)
		);
	}

	/**
	 * 指定した項目をユーザーが AI に任せているかを返す。
	 *
	 * @param int    $user_id ユーザー ID.
	 * @param string $item    項目キー.
	 * @return bool 許可されている場合は true。
	 */
	public static function allows( $user_id, $item ) {
		if ( ! isset( self::items()[ $item ] ) ) {
			return false;
		}
		$settings = self::get( $user_id );
		return ( 'all' === $settings['mode'] && ! self::items()[ $item ]['default_denied'] ) || in_array( $item, $settings['allowed'], true );
	}

	/**
	 * 登録済み操作だけで接続一覧用の件数を返す。
	 *
	 * @param int $user_id ユーザー ID.
	 * @return string 件数の表示。
	 */
	public static function summary( $user_id ) {
		$items   = self::items();
		$allowed = 0;
		foreach ( $items as $key => $item ) {
			if ( self::allows( $user_id, $key ) ) {
				++$allowed;
			}
		}
		if ( 'all' === self::get( $user_id )['mode'] ) {
			$excluded = count( $items ) - $allowed;
			/* translators: %d: number of excluded operations. */
			return $excluded ? sprintf( __( 'All (except %d)', 'vk-ai-connector-core' ), $excluded ) : __( 'All', 'vk-ai-connector-core' );
		}
		/* translators: 1: number of allowed operations, 2: total operations. */
		return sprintf( __( 'Some (%1$d of %2$d)', 'vk-ai-connector-core' ), $allowed, count( $items ) );
	}

	/**
	 * 道具の操作と記事状態から項目を選ぶ。
	 *
	 * @param string               $name  道具名.
	 * @param array<string, mixed> $input 入力.
	 * @return string|null 項目キー。読み取りは null、未知の道具は空文字。
	 */
	public static function item_for_ability( $name, $input ) {
		$operation = substr( $name, strlen( 'vk-ai-connector-core/' ) );
		$map       = array(
			'list-templates'       => 'list_templates',
			'get-template'         => 'get_template',
			'update-template'      => 'update_template',
			'reset-template'       => 'reset_template',
			'list-template-parts'  => 'list_template_parts',
			'get-template-part'    => 'get_template_part',
			'update-template-part' => 'update_template_part',
			'reset-template-part'  => 'reset_template_part',
			'list-navigation'      => 'list_navigation',
			'get-navigation'       => 'get_navigation',
			'update-navigation'    => 'update_navigation',
			'list-widget-areas'    => 'list_widget_areas',
			'get-widget-area'      => 'get_widget_area',
			'add-widget-blocks'    => 'add_widget_blocks',
			'update-block-widget'  => 'update_block_widget',
			'delete-widget'        => 'delete_widget',
			'create-term'          => 'term_write',
			'update-term'          => 'term_write',
			'delete-term'          => 'term_delete',
			'create-draft'         => 'draft',
			'publish-post'         => 'publish',
			'trash-post'           => 'trash',
			'upload-media'         => 'image',
			'search-media'         => 'search_media',
			'request-media-upload' => 'image',
			'request-images'       => 'image',
			'update-pattern'       => 'update_pattern',
		);
		if ( in_array( $operation, array( 'get-post', 'list-post-types', 'get-site-info', 'get-requested-images', 'list-patterns', 'get-pattern' ), true ) ) {
			return null;
		}
		if ( 'update-post' === $operation ) {
			$post = get_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
			return $post && in_array( $post->post_status, array( 'draft', 'pending', 'auto-draft' ), true ) ? 'draft' : 'live';
		}
		return isset( $map[ $operation ] ) ? $map[ $operation ] : '';
	}

	/**
	 * 道具の実行に必要な項目をすべて返す。
	 *
	 * パターンの書き換えは、下書き・レビュー待ちと、同期しておらず直接の参照も無いものは 1 項目。
	 * それ以外は、パターンと公開中の記事の 2 項目が必要。
	 *
	 * 現在のユーザーが両方の項目を任せている場合は、参照を調べずに 2 項目を返す。
	 *
	 * @param string               $name             道具名.
	 * @param array<string, mixed> $input            入力.
	 * @param bool                 $check_references 参照を調べるか。false なら、参照で変わる分を含めない.
	 * @return string[] 項目キー。読み取りは空の配列、未知の道具は空文字 1 件。
	 */
	public static function items_for_ability( $name, $input, $check_references = true ) {
		$item = self::item_for_ability( $name, $input );
		if ( null === $item ) {
			return array();
		}
		if ( PatternAbilities::UPDATE_ABILITY !== $name ) {
			return array( $item );
		}

		// 対象が分からない場合は、2 項目を必要とする側に倒す.
		$post = get_post( isset( $input['id'] ) ? (int) $input['id'] : 0 );
		$both = array( $item, 'live' );
		if ( ! $post ) {
			return $both;
		}
		if ( in_array( $post->post_status, array( 'draft', 'pending' ), true ) ) {
			return array( $item );
		}
		if ( PatternAbilities::is_synced( $post->ID ) ) {
			return $both;
		}

		// 両方を任せていれば、参照の有無で可否は変わらない.
		$user_id = get_current_user_id();
		if ( self::allows( $user_id, $item ) && self::allows( $user_id, 'live' ) ) {
			return $both;
		}
		return $check_references && PatternReferences::exists( $post->ID ) ? $both : array( $item );
	}

	/**
	 * 必要な項目をすべて任せているかを判定する。
	 *
	 * @param int      $user_id ユーザー ID.
	 * @param string[] $items   必要な項目キー.
	 * @return true|\WP_Error すべて許可されていれば true。足りなければ、足りない項目を示すエラー。
	 */
	public static function check_items( $user_id, $items ) {
		$missing = array();
		foreach ( $items as $item ) {
			if ( ! self::allows( $user_id, $item ) ) {
				$missing[] = $item;
			}
		}
		return $missing ? self::denied( $user_id, $missing, $items ) : true;
	}

	/**
	 * 不許可の説明を WP_Error で返す。
	 *
	 * @param int             $user_id  ユーザー ID.
	 * @param string|string[] $missing  任せていない項目キー.
	 * @param string[]        $required 操作に必要な項目キー.
	 * @return \WP_Error 不許可エラー。
	 */
	public static function denied( $user_id, $missing, $required = array() ) {
		$missing = (array) $missing;
		$items   = self::items();
		if ( array_diff( $missing, array_keys( $items ) ) ) {
			return new \WP_Error( 'vk_ai_connector_core_unregistered_operation', __( 'This operation is unavailable because it is not registered.', 'vk-ai-connector-core' ), array( 'status' => 403 ) );
		}
		$user        = get_userdata( $user_id );
		$labels      = array_map(
			static function ( $key ) use ( $items ) {
				return $items[ $key ]['label'];
			},
			$missing
		);
		$label       = implode( __( ', ', 'vk-ai-connector-core' ), $labels );
		$profile_url = admin_url( 'profile.php#vk-ai-connector-core-connections' );
		$edit_url    = admin_url( 'user-edit.php?user_id=' . (int) $user_id . '#vk-ai-connector-core-connections' );
		/* translators: 1: connected user's name, 2: operation label. */
		$message  = sprintf( __( 'AI connected as %1$s is not allowed to %2$s on this site.', 'vk-ai-connector-core' ), $user ? $user->display_name : '', $label );
		$message .= ' ' . __( 'Nothing was changed.', 'vk-ai-connector-core' );
		// 2 項目が必要な操作は、片方だけ任せても実行できないことを伝える.
		if ( in_array( 'update_pattern', $required, true ) && in_array( 'live', $required, true ) ) {
			/* translators: 1: operation label, 2: operation label. */
			$message .= ' ' . sprintf( __( 'Rewriting this pattern can affect what is published on the site, so it requires both "%1$s" and "%2$s".', 'vk-ai-connector-core' ), $items['update_pattern']['label'], $items['live']['label'] );
		}
		if ( count( $labels ) > 1 ) {
			/* translators: %s: localized list of operation labels. */
			$message .= ' ' . sprintf( __( 'The user can enable all of the following under AI Connections on their profile, or an administrator can enable them on the user edit screen: %s.', 'vk-ai-connector-core' ), $label );
		} else {
			/* translators: %s: operation label. */
			$message .= ' ' . sprintf( __( 'The user can enable "%s" under AI Connections on their profile, or an administrator can enable it on the user edit screen.', 'vk-ai-connector-core' ), $label );
		}
		/* translators: 1: profile URL, 2: user edit URL. */
		$message .= ' ' . sprintf( __( 'User: %1$s Administrator: %2$s', 'vk-ai-connector-core' ), $profile_url, $edit_url );
		$message .= ' ' . __( 'AI cannot change this setting.', 'vk-ai-connector-core' );
		$message .= ' ' . __( 'Ask a person to perform the operation in the editor if urgent.', 'vk-ai-connector-core' );
		return new \WP_Error( 'vk_ai_connector_core_ai_operation_denied', $message, array( 'status' => 403 ) );
	}
}
