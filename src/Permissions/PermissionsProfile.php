<?php
/**
 * プロフィール画面の AI 操作許可欄。
 *
 * @package vk-ai-connector-core
 */

namespace VektorInc\AiConnectorCore\Permissions;

use VektorInc\AiConnectorCore\OAuth\OauthConnections;

/**
 * プロフィールの表示と保存。
 *
 * @internal
 */
class PermissionsProfile {
	/**
	 * 対象ごとにまとめた操作許可表と一括選択ボタンを表示する。
	 *
	 * 表示対象のユーザーに OAuth 接続が無ければ何も出さない。
	 *
	 * @param \WP_User $user 表示中のユーザー.
	 * @return void
	 */
	public static function render( $user ) {
		if ( is_network_admin() || ! current_user_can( 'edit_user', $user->ID ) ) {
			return;
		}
		if ( ! OauthConnections::vk_ai_connector_core_has_connections( $user->ID ) ) {
			return;
		}
		$settings = AiPermissions::get( $user->ID );

		// 離れて定義された項目も、対象ごとにまとめる.
		$groups = array();
		foreach ( AiPermissions::items() as $key => $item ) {
			$groups[ $item['group'] ][ $key ] = $item;
		}

		?>
		<table class="form-table" role="presentation"><tr>
		<th scope="row"><?php esc_html_e( 'Operations entrusted to AI', 'vk-ai-connector-core' ); ?></th>
		<td>
			<fieldset>
				<legend class="screen-reader-text"><span><?php esc_html_e( 'Operations entrusted to AI', 'vk-ai-connector-core' ); ?></span></legend>
				<?php
				$roles = array_map(
					static function ( $role ) {
						return translate_user_role( wp_roles()->roles[ $role ]['name'] ?? $role );
					},
					$user->roles
				);
				?>
				<p class="description vk-ai-permissions-overview"><?php printf( /* translators: 1: user's role names, 2: save button name. */ esc_html__( 'AI can only perform operations allowed by this user’s role (%1$s) and enabled here. Press “%2$s” to apply the change to all connected AI immediately.', 'vk-ai-connector-core' ), esc_html( implode( ', ', $roles ) ), esc_html( get_current_user_id() === $user->ID ? __( 'Update Profile', 'vk-ai-connector-core' ) : __( 'Update User', 'vk-ai-connector-core' ) ) ); ?></p>
				<?php wp_nonce_field( 'vk_ai_permissions_' . $user->ID, 'vk_ai_permissions_nonce' ); ?>
				<div class="vk-ai-permissions-option">
					<label><input type="radio" name="vk_ai_permissions_mode" value="all" aria-describedby="vk-ai-permissions-all-description" <?php checked( $settings['mode'], 'all' ); ?> /><?php esc_html_e( 'Allow everything this user can do', 'vk-ai-connector-core' ); ?></label>
					<p class="description" id="vk-ai-permissions-all-description"><?php esc_html_e( 'Future AI operations will also be allowed.', 'vk-ai-connector-core' ); ?></p>
					<?php
					$explicit_items = array_filter(
						AiPermissions::items(),
						static function ( $item ) {
							return $item['default_denied'];
						}
					);
					?>
					<?php if ( $explicit_items ) : ?>
						<div id="vk-ai-permissions-explicit" class="vk-ai-permissions-explicit">
							<p><?php esc_html_e( 'The following operations remain unavailable until you enable them.', 'vk-ai-connector-core' ); ?></p>
							<table class="widefat vk-ai-permissions-table">
								<caption class="screen-reader-text"><?php esc_html_e( 'The following operations remain unavailable until you enable them.', 'vk-ai-connector-core' ); ?></caption>
								<tbody>
								<?php foreach ( $explicit_items as $key => $item ) : ?>
									<?php $description_id = 'vk-ai-permissions-explicit-' . $key; ?>
									<tr class="<?php echo $item['note'] ? 'has-note' : ''; ?>">
										<th scope="row" id="<?php echo esc_attr( $description_id . '-group' ); ?>"><?php echo esc_html( $item['group_label'] ); ?></th>
										<td class="vk-ai-permissions-operation"><label><input type="checkbox" name="vk_ai_permissions_explicit[]" value="<?php echo esc_attr( $key ); ?>" aria-describedby="<?php echo esc_attr( $description_id . '-group' . ( $item['note'] ? ' ' . $description_id . '-note' : '' ) ); ?>" <?php checked( in_array( $key, $settings['allowed'], true ) ); ?> /><span><?php echo esc_html( $item['label'] ); ?></span></label></td>
										<td class="vk-ai-permissions-note">
										<?php
										if ( $item['note'] ) :
											?>
											<span id="<?php echo esc_attr( $description_id . '-note' ); ?>"><?php echo esc_html( $item['note'] ); ?></span>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
								</tbody>
							</table>
						</div>
					<?php endif; ?>
				</div>
				<div class="vk-ai-permissions-option">
					<label><input type="radio" name="vk_ai_permissions_mode" value="select" aria-describedby="vk-ai-permissions-select-description" <?php checked( $settings['mode'], 'select' ); ?> /><?php esc_html_e( 'Choose operations to allow', 'vk-ai-connector-core' ); ?></label>
					<p class="description" id="vk-ai-permissions-select-description"><?php esc_html_e( 'Future AI operations will remain unavailable until enabled here.', 'vk-ai-connector-core' ); ?></p>
				</div>
				<div id="vk-ai-permissions-choices">
					<p><?php esc_html_e( 'Connected AI can always read posts and patterns, including drafts, and see the site name and WordPress version.', 'vk-ai-connector-core' ); ?></p>

					<div class="vk-ai-permissions-bulk" hidden>
						<button type="button" class="button" data-selected="true" data-message="<?php esc_attr_e( 'All operations selected.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Select all', 'vk-ai-connector-core' ); ?></button>
						<button type="button" class="button" data-selected="false" data-message="<?php esc_attr_e( 'All operations deselected.', 'vk-ai-connector-core' ); ?>"><?php esc_html_e( 'Deselect all', 'vk-ai-connector-core' ); ?></button>
					</div>
					<span class="screen-reader-text vk-ai-permissions-status" role="status" aria-atomic="true"></span>
					<table class="widefat vk-ai-permissions-table">
						<caption class="screen-reader-text"><?php esc_html_e( 'Choose operations to allow', 'vk-ai-connector-core' ); ?></caption>
						<thead><tr>
							<th scope="col"><?php esc_html_e( 'Target', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Operations to allow', 'vk-ai-connector-core' ); ?></th>
							<th scope="col"><?php esc_html_e( 'Notes', 'vk-ai-connector-core' ); ?></th>
						</tr></thead>
						<?php foreach ( $groups as $group => $items ) : ?>
							<tbody>
							<?php
							$first    = true;
							$group_id = 'vk-ai-permissions-group-' . sanitize_key( $group );
							foreach ( $items as $key => $item ) :
								$note_id = 'vk-ai-permissions-' . $key . '-description';
								?>
								<tr class="<?php echo $item['note'] ? 'has-note' : ''; ?>">
									<?php if ( $first ) : ?>
										<th scope="rowgroup" rowspan="<?php echo esc_attr( count( $items ) ); ?>" id="<?php echo esc_attr( $group_id ); ?>"><?php echo esc_html( reset( $items )['group_label'] ); ?></th>
										<?php $first = false; ?>
									<?php endif; ?>
									<td class="vk-ai-permissions-operation"><label><input type="checkbox" name="vk_ai_permissions_allowed[]" value="<?php echo esc_attr( $key ); ?>" aria-describedby="<?php echo esc_attr( $group_id . ( $item['note'] ? ' ' . $note_id : '' ) ); ?>" <?php checked( in_array( $key, $settings['allowed'], true ) ); ?> /><span><?php echo esc_html( $item['label'] ); ?></span></label></td>
									<td class="vk-ai-permissions-note">
										<?php if ( $item['note'] ) : ?>
											<span id="<?php echo esc_attr( $note_id ); ?>"><?php echo esc_html( $item['note'] ); ?></span>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						<?php endforeach; ?>
					</table>
				</div>
			</fieldset>
		</td></tr></table>
		<?php
	}

	/**
	 * 権限と nonce を確かめて保存する。
	 *
	 * @param int $user_id 保存対象のユーザー ID.
	 * @return void
	 */
	public static function save( $user_id ) {
		if ( is_network_admin() || ! current_user_can( 'edit_user', $user_id ) || ! isset( $_POST['vk_ai_permissions_nonce'], $_POST['vk_ai_permissions_mode'] ) ) {
			return;
		}
		$nonce = sanitize_text_field( wp_unslash( $_POST['vk_ai_permissions_nonce'] ) );
		if ( ! wp_verify_nonce( $nonce, 'vk_ai_permissions_' . $user_id ) ) {
			return;
		}
		$mode = sanitize_key( wp_unslash( $_POST['vk_ai_permissions_mode'] ) );
		// 項目ごとに入力元を分け、通常操作の選択を全許可でも保持する.
		$allowed = array();
		$items   = AiPermissions::items();
		foreach ( $items as $key => $item ) {
			$field = 'all' === $mode && $item['default_denied'] ? 'vk_ai_permissions_explicit' : 'vk_ai_permissions_allowed';
			if ( isset( $_POST[ $field ] ) && is_array( $_POST[ $field ] ) && in_array( $key, wp_unslash( $_POST[ $field ] ), true ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- 登録済みキーとの完全一致で検証する。
				$allowed[] = $key;
			}
		}
		// 無効化中のプラグインの設定は送信値で上書きしない.
		$allowed = array_merge( array_diff( AiPermissions::get( $user_id )['allowed'], array_keys( $items ) ), $allowed );
		AiPermissions::save( $user_id, $mode, $allowed );
	}
}
