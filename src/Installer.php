<?php
/**
 * Full Site Installer
 *
 * @package vektor-inc/fullsite-installer
 * @license GPL-2.0+
 *
 * @version 0.1.0
 */
namespace VektorInc\FullSiteInstaller;

// sites.json の URL
define( 'SITES_JSON_API_URL', 'https://vk-fullsite-installer.com/wp-json/vkfsiw/v1/sites' );

// サイトデータのカウンター用 API の URL
define( 'SITES_COUNTER_API_URL', 'https://vk-fullsite-installer.com/wp-json/vkfsiw/v1/counter' );

// ライセンス認証用 API の URL
define( 'LICENSE_CHECK_API_URL', 'https://vk-fullsite-installer.com/wp-json/vkfsiw/v1/license' );

// Vektor Passport の購入 URL
define( 'PASSPORT_PURCHASE_URL', 'https://vws.vektor-inc.co.jp/product/vektor-passport-1y' );

// VK Booking Manager Pro の購入 URL
define( 'BOOKING_MANAGER_PRO_PURCHASE_URL', 'https://vws.vektor-inc.co.jp/product/vk-booking-manager-pro' );

// sites.json の license_type の種類
define( 'VK_FULLSITE_INSTALLER_LICENSE_TYPE_FREE', 'free' );
define( 'VK_FULLSITE_INSTALLER_LICENSE_TYPE_SITE', 'site' );
define( 'VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT', 'passport' );
define( 'VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT_AND_SITE', 'passport_and_site' );
define( 'VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO', 'booking_manager_pro' );
define( 'VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO_AND_SITE', 'booking_manager_pro_and_site' );

use VektorInc\FullSiteInstaller\LicenseChecker;

/**
 * Installer クラス
 *
 * このクラスは、VK FullSite Installer プラグインのメイン機能を提供します。
 * サイトのインポート、設定画面の表示、ライセンス認証などを行います。
 */
class Installer {

	/**
	 * ライセンスの種類
	 */
	public static $license_type_name_array = [
		VK_FULLSITE_INSTALLER_LICENSE_TYPE_FREE => '無料',
		VK_FULLSITE_INSTALLER_LICENSE_TYPE_SITE => 'サイトライセンス',
		VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT => 'Vektor Passport',
		VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT_AND_SITE => 'Vektor Passport + サイトライセンス',
		VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO => 'VK Booking Manager Pro',
		VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO_AND_SITE => 'VK Booking Manager Pro + サイトライセンス',
	];

	/**
	 * ライセンスキー入力欄の定義配列
	 *
	 * デモサイト一覧画面のライセンスキー入力欄、インポート後の保存処理、
	 * ライセンス認証 API への送信を、すべてこの配列からループで組み立てる。
	 * 新しい製品のライセンスキーに対応する場合は、ここへ1ブロック追加するだけでよい。
	 *
	 * 各要素の意味:
	 * - label         : 入力欄に表示するラベル文言
	 * - field         : $_POST のフィールド名（既存の入力値との互換のため、既存名は変更しない）
	 * - save_button   : 保存ボタンの name 属性（既存名は変更しない）
	 * - api_param     : ライセンス認証 API へ送るクエリパラメータ名（既存名は変更しない）
	 * - error_message : 認証エラー時に表示するメッセージ
	 * - license_types : この入力欄を表示する license_type（サイトの区分）の一覧
	 * - purchase_url  : 購入ボタンの遷移先。null の場合はデモサイトごとの購入リンク（shop-item.buy-link）を使う
	 * - price_note    : 販売価格の注記に足す文言（HTML 可・不要な区分は空文字列）
	 * - kind          : 認証結果の扱い方の区分。'product'（製品ライセンス。サイトライセンスが未認証でも単独で使える）
	 *                   または 'site'（サイトライセンス）。
	 *                   注意: 認証結果の status（success_passport / success_product）は製品同士を区別しない。
	 *                   そのため、同一区分（license_types の1つの値）に kind = 'product' のスロットを
	 *                   2つ以上該当させる構成にする場合は、API 側が「どの api_param が成功したか」の
	 *                   一覧を返す形に変更してから行うこと。変更せずに追加すると、
	 *                   displaySiteListPage() 側は「どちらが通ったか判断できない」として
	 *                   該当する製品キーをまとめてクリアする（フェイルクローズ）ため、
	 *                   認証が通ったはずのキーまで毎回消える不具合になる。
	 *                   また、このフェイルクローズは error_message（例:「◯◯ライセンスキーが間違っています。」）
	 *                   をそのまま流用して表示するため、認証が通ったキーにも「入力が誤り」の文言が出てしまう。
	 *                   API 側の変更に着手する際は、この error_message の流用も先に見直すこと
	 * - key_options   : インポート後にライセンスキーを保存するオプション名の一覧。
	 *                   文字列ならそのオプションへ直接 update_option() する。
	 *                   array( 'option' => オプション名, 'sub_key' => 配列内のキー名 ) の形なら、
	 *                   get_option() で取得した配列の該当キーだけを書き換えて保存する
	 *                   （VK Blocks Pro のように、複数設定をまとめて持つオプションのための書き込み方法）
	 * - send_always   : ライセンス認証 API へ常にこのパラメータを送るかどうか。
	 *                   true（passport / site）は既存2区分で、選択中のサイトの区分に関わらず
	 *                   常に送る（空文字でも送る）。これは main のリクエストの形をそのまま保つためで、
	 *                   ここを該当時のみ送る形に変えると、API 側が「値が無い＝そのパラメータでの認証を試みていない」
	 *                   ではなく「空文字を渡された＝認証失敗」と解釈した場合に、既存の Vektor Passport /
	 *                   サイトライセンスのみのサイトで認証が通らなくなる後退を招く。
	 *                   false（booking_manager_pro 以降の新しい製品）は、選択中のサイトの区分が
	 *                   license_types に該当するときだけ送る。既存4区分（free/site/passport/passport_and_site）
	 *                   のリクエストの形を変えないため
	 */
	private static $license_key_fields = array(
		'passport' => array(
			'label'         => 'Vektor Passport ライセンスキー',
			'field'         => 'license_key_vektor_passport',
			'save_button'   => 'save_license_key_vektor_passport',
			'api_param'     => 'passport_license_key',
			'error_message' => 'Vektor Passport ライセンスキーが間違っています。',
			'license_types' => array(
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT,
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT_AND_SITE,
			),
			'purchase_url'  => PASSPORT_PURCHASE_URL,
			// price_note は静的プロパティの初期値（PHP の制約で関数呼び出しを含められない）のため、
			// URL は固定の定数文字列をそのまま埋め込んでいる（外部入力ではないため esc_url() は不要）
			'price_note'    => '<span class="vkfsi_price_passport">※ 別途 <a href="https://vws.vektor-inc.co.jp/vektor-passport" target="_blank">Vektor Passport</a> が必要です</span>',
			'kind'          => 'product',
			'send_always'   => true,
			'key_options'   => array(
				'lightning-g3-pro-unit-license-key',
				'vk_ab_testing_license_key',
				'smaveksive-license-key',
				'vk-smaponsive-block-license-key',
				array(
					'option'  => 'vk_blocks_options',
					'sub_key' => 'vk_blocks_pro_license_key',
				),
			),
		),
		'booking_manager_pro' => array(
			'label'         => 'VK Booking Manager Pro ライセンスキー',
			'field'         => 'license_key_booking_manager_pro',
			'save_button'   => 'save_license_key_booking_manager_pro',
			'api_param'     => 'product_license_key',
			'error_message' => 'VK Booking Manager Pro ライセンスキーが間違っています。',
			'license_types' => array(
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO,
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO_AND_SITE,
			),
			'purchase_url'  => BOOKING_MANAGER_PRO_PURCHASE_URL,
			// price_note の URL 埋め込みについては passport 側の price_note のコメントを参照
			'price_note'    => '<span class="vkfsi_price_passport">※ 別途 <a href="' . BOOKING_MANAGER_PRO_PURCHASE_URL . '" target="_blank">VK Booking Manager Pro</a> が必要です</span>',
			'kind'          => 'product',
			'send_always'   => false,
			'key_options'   => array(
				'vk-booking-manager-pro-license-key',
			),
		),
		'site' => array(
			'label'         => 'サイトライセンスキー',
			'field'         => 'license_key_site',
			'save_button'   => 'save_license_key_site',
			'api_param'     => 'site_license_key',
			'error_message' => 'サイトライセンスキーが間違っています。',
			'license_types' => array(
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_SITE,
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_PASSPORT_AND_SITE,
				VK_FULLSITE_INSTALLER_LICENSE_TYPE_BOOKING_MANAGER_PRO_AND_SITE,
			),
			'purchase_url'  => null,
			'price_note'    => '',
			'kind'          => 'site',
			'send_always'   => true,
			'key_options'   => array(),
		),
	);

	/**
	 * 初期化するライセンス設定の保存先をまとめて取得する。
	 *
	 * @return array 文字列または option / sub_key 形式の保存先一覧。
	 */
	private static function getLicenseResetOptions() {
		// 入力欄の保存先に、各製品の保存処理で確認した固定の保存先を加える。
		$options = array(
			'lightning-pro-license-key',
			'vk-filter-search-license-key',
			'vk_accelerator_license_key',
			'vkwpm_license_key',
		);
		foreach ( self::$license_key_fields as $field ) {
			$options = array_merge( $options, $field['key_options'] );
		}
		return $options;
	}

	/**
	 * 空文字以外のライセンス設定を初期化し、DB を読み直して確認する。
	 *
	 * @return bool すべての対象を初期化できた場合は true。
	 */
	private static function resetLicenseSettings() {
		global $wpdb;

		$targets = self::getLicenseResetOptions();
		$success = true;

		// SQL 取り込み前の値で更新が省略されないよう、option キャッシュを破棄する。
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		foreach ( $targets as $target ) {
			$name = is_array( $target ) ? $target['option'] : $target;
			wp_cache_delete( $name, 'options' );
		}

		// DB 上で空文字以外の設定だけを更新し、未登録の保存先は追加しない。
		foreach ( $targets as $target ) {
			$name  = is_array( $target ) ? $target['option'] : $target;
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( $wpdb->last_error ) {
				$success = false;
				continue;
			}
			$value = maybe_unserialize( $value );
			if ( is_array( $target ) ) {
				if ( is_array( $value ) && isset( $value[ $target['sub_key'] ] ) && '' !== $value[ $target['sub_key'] ] ) {
					$value[ $target['sub_key'] ] = '';
					update_option( $name, $value );
				}
			} elseif ( null !== $value && '' !== $value ) {
				update_option( $name, '' );
				$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
				if ( null !== $value && '' !== $value ) {
					$wpdb->update( $wpdb->options, array( 'option_value' => '' ), array( 'option_name' => $name ) );
					wp_cache_delete( $name, 'options' );
					wp_cache_delete( 'alloptions', 'options' );
					wp_cache_delete( 'notoptions', 'options' );
				}
			}
		}

		// 更新結果はキャッシュを経由せず、すべての保存先を確認する。
		foreach ( $targets as $target ) {
			$name  = is_array( $target ) ? $target['option'] : $target;
			$value = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
			if ( $wpdb->last_error ) {
				$success = false;
				continue;
			}
			$value = maybe_unserialize( $value );
			if ( is_array( $target ) ) {
				if ( is_array( $value ) && isset( $value[ $target['sub_key'] ] ) && '' !== $value[ $target['sub_key'] ] ) {
					$success = false;
				}
			} elseif ( null !== $value && '' !== $value ) {
				$success = false;
			}
		}
		return $success;
	}

	/**
	 * ライセンス設定の初期化を確認できなかった場合の案内を表示する。
	 * Use a relative admin URL because siteurl may still point to the imported site.
	 *
	 * @return void
	 */
	private static function displayLicenseResetWarning() {
		echo '<div class="notice notice-warning"><p>';
		echo esc_html__( '一部の製品のライセンス設定を初期化できませんでした。', 'fullsite-installer' );
		echo esc_html__( '各製品の設定画面でライセンスキーを確認してください。', 'fullsite-installer' );
		echo ' <a href="' . esc_url( 'plugins.php' ) . '">' . esc_html__( 'インストール済みプラグインを開く', 'fullsite-installer' ) . '</a>';
		echo '</p></div>';
	}

	// 変更しないテーブルの配列
	public static $skip_table_array = array(
		'wp_users',
		'wp_usermeta',
	);

	/**
	 * プラグインの初期化処理
	 */
	public static function init() {
		add_action( 'admin_footer', array( __CLASS__, 'getSvgSprite' ) );
	}

	/**
	 * SVGスプライトの取得
	 */
	public static function getSvgSprite() {
		$path = __DIR__ . '/assets/images/icon.svg';
		if ( file_exists( $path ) ) {
			echo file_get_contents( $path );
		}
	}

	/**
	 * Execute the plugin.
	 */
	public static function execute() {
		// 処理終了メッセージの表示
		if ( isset( $_GET[ 'imported' ] ) ) {
			self::displayImportEndPage();
			return;
		}

		// インポート処理
		if ( isset( $_POST[ 'start_import' ] ) ) {
			self::importSite();
			return;
		}

		// インポート用フォーム（サイト名等の入力画面）
		if ( isset( $_POST['select_site'] ) ) {
			self::displayImportForm();
			return;
		}

		// サイト一覧の表示
		self::displaySiteListPage();
	}

	/**
	 * Display the import end page.
	 *
	 * This function is called when the import process is completed.
	 * It shows a message indicating that the import has finished and deactivates the plugin.
	 */
	public static function displayImportEndPage() {
		if ( ! empty( $_GET['license_settings_warning'] ) ) {
			self::displayLicenseResetWarning();
		}

		// パーマリンクの再設定
		flush_rewrite_rules();

		// タイトル画像
		$titleImage = self::getSvgImageTag( __DIR__ . '/assets/images/admin.svg', 'VK FullSite Installer 設定' );

		// 管理画面のインポートページを表示
		require_once __DIR__ . '/views/import-end.php';

		// プラグインを無効化
		$deactivate_plugins = array( 'vk-fullsite-installer', 'vk-fullsite-installer-beta-tester' );
		foreach ( $deactivate_plugins as $plugin ) {
			deactivate_plugins( $plugin . '/' . $plugin . '.php' );
		}
	}

	/**
	 * Display the import form.
	 *
	 * This function is called when the user selects a site to import.
	 * It shows a form where the user can enter the site code and license keys.
	 */
	public static function displayImportForm() {
		// タイトル画像
		$titleImage = self::getSvgImageTag( __DIR__ . '/assets/images/admin.svg', 'VK FullSite Installer 設定' );

		// インポートページを表示
		require_once __DIR__ . '/views/import-form.php';
	}

	/**
	 * Import the selected site.
	 *
	 * This function is called when the user submits the import form.
	 * It processes the import of the selected site based on the provided site code and license keys.
	 */
	public static function importSite() {

		//// インポート処理前の入力値チェック ////

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do this action.', 'default' ) );
		}
		if ( ! isset( $_POST[ 'vkfsi_import_nonce' ] ) || ! wp_verify_nonce( $_POST[ 'vkfsi_import_nonce' ], 'vkfsi_start_import' ) ) {
			wp_die( esc_html__( 'Invalid request.', 'default' ) );
		}

		// データ URL のチェック
		if ( ! isset( $_POST[ 'vkfsi_data_url' ] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>インポートするサイトを選択してください。</p></div>';
			return;
		}

		// 必須入力項目のチェック
		$validate_flag = true;

		if ( empty( $_POST[ 'content_user_id' ] ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>コンテンツの所有者を指定してください。</p></div>';
			$validate_flag = false;
		}

		if ( ! isset( $_POST[ 'confirm_import' ] ) || $_POST[ 'confirm_import' ] !== 'yes' ) {
			echo '<div class="notice notice-error is-dismissible"><p>インポートを確認するチェックボックスをオンにしてください。</p></div>';
			$validate_flag = false;
		}

		if ( ! isset( $_POST[ 'confirm_import_database' ] ) || $_POST[ 'confirm_import_database' ] !== 'yes' ) {
			echo '<div class="notice notice-error is-dismissible"><p>データベースの更新に関する確認のチェックボックスをオンにしてください。</p></div>';
			$validate_flag = false;
		}

		if ( ! isset( $_POST[ 'confirm_import_maintenance' ] ) || $_POST[ 'confirm_import_maintenance' ] !== 'yes' ) {
			echo '<div class="notice notice-error is-dismissible"><p>メンテナンスモードに関する確認のチェックボックスをオンにしてください。</p></div>';
			$validate_flag = false;
		}

		// 入力エラーがあれば処理終了
		if ( ! $validate_flag ) {
			return;
		}

		//// ここからインポート処理 ////
		global $wpdb;

		// WordPress アドレスとサイトアドレスを事前に取得（http / https は管理画面の開き方ではなく保存値で決める）
		$site_url = get_option( 'siteurl' );
		$home_url = get_option( 'home' );

		// WordPress のサイト名を取得
		$site_name = get_bloginfo( 'name' );

		// 管理者メールアドレスを取得
		$admin_email = get_option( 'admin_email' );

		// 各入力値の取得
		$data_url = esc_url_raw( $_POST[ 'vkfsi_data_url' ] );
		$content_user_id = intval( $_POST[ 'content_user_id' ] );

		// インポート用ディレクトリの作成
		$import_dir = WP_CONTENT_DIR . '/vk-fullsite-installer';
		// 前回のインポートの残りを今回の要件確認の対象にしないよう、既存のディレクトリは空にして作り直す
		if ( file_exists( $import_dir ) || is_link( $import_dir ) ) {
			self::removeDirectory( $import_dir );
		}
		// 削除できなかった場合は、前回の残りが混ざらないよう中止する（この時点では DB にもファイルにも触れていない）
		if ( file_exists( $import_dir ) || is_link( $import_dir ) ) {
			// translators: %s: 括弧で囲んだ、削除できなかったフォルダのパス（翻訳しない値）
			$remove_failed_message = sprintf( esc_html__( '前回のインポートで残ったファイル%sを削除できなかったため、インポートを中止しました。既存のサイトには変更を加えていません。このフォルダを削除してから、もう一度インポートしてください。', 'fullsite-installer' ), '<span style="display: inline-block; max-width: 100%; overflow-wrap: anywhere;">' . esc_html( '（' . self::getDisplayPath( $import_dir ) . '）' ) . '</span>' );
			echo '<div class="notice notice-error is-dismissible" style="line-break: strict;"><p>' . $remove_failed_message . '</p></div>';
			return;
		}
		mkdir( $import_dir, 0755, true );

		// ZIP ファイルのダウンロード
		$zip_file = $import_dir . '/' . basename( $data_url );
		$response = wp_remote_get( $data_url, array( 'timeout' => 300 ) );
		if ( is_wp_error( $response ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>インポートデータのダウンロードに失敗しました。</p></div>';
			return;
		}
		file_put_contents( $zip_file, wp_remote_retrieve_body( $response ) );
		unset( $response );

		// ZIP ファイルの解凍
		$zip = new \ZipArchive();
		if ( $zip->open( $zip_file ) === TRUE ) {
			$zip->extractTo( $import_dir );
			$zip->close();
			unlink( $zip_file ); // ZIP ファイルを削除
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>Zip ファイルの解凍に失敗しました。</p></div>';
			return;
		}
		unset( $zip );

		// 分割するディレクトリのリスト
		$split_dirs = array( 'uploads', 'plugins', 'themes' );
		foreach ( $split_dirs as $split_dir ) {
			// 分割されたデータの URL
			$split_data_url = str_replace( '.zip', '-' . $split_dir . '.zip', $data_url );

			// ZIP ファイルのダウンロード
			$split_zip_file = $import_dir . '/' . basename( $split_data_url );
			$response = wp_remote_get( $split_data_url, array( 'timeout' => 300 ) );

			// ファイルが存在しない場合もあるのでそれに対処
			$status_code_404 = 404;
			if ( is_wp_error( $response ) ) {
				unset( $response );
				continue;
			} elseif ( wp_remote_retrieve_response_code( $response ) == $status_code_404 ) {
				unset( $response );
				continue;
			}
			file_put_contents( $split_zip_file, wp_remote_retrieve_body( $response ) );
			unset( $response );

			// ZIP ファイルの解凍
			$split_zip = new \ZipArchive();
			if ( $split_zip->open( $split_zip_file ) === TRUE ) {
				$split_zip->extractTo( $import_dir );
				$split_zip->close();
				unlink( $split_zip_file ); // ZIP ファイルを削除
			} else {
				echo '<div class="notice notice-error is-dismissible"><p>Zip ファイルの解凍に失敗しました。</p></div>';
				return;
			}
			unset( $split_zip );
		}

		// 展開したテーマ・プラグインの必要バージョンを確認（既存データに触れる前に中止できるようここで行う）
		$unreadable_errors = self::getUnreadableDirectoryErrors( $import_dir );
		$requirement_errors = empty( $unreadable_errors ) ? self::getRequirementErrors( self::getMaxRequirements( self::collectRequirements( $import_dir ) ) ) : array();
		if ( ! empty( $unreadable_errors ) || ! empty( $requirement_errors ) ) {
			// 中止する前に展開したファイルを削除し、残ってしまった場合は通知で案内する（通知を出す前に結果を確認する）
			self::removeDirectory( $import_dir );
			$remove_failed = file_exists( $import_dir ) || is_link( $import_dir );
			echo '<div class="notice notice-error is-dismissible" style="line-break: strict;">';
			if ( ! empty( $unreadable_errors ) ) {
				echo '<p>' . esc_html__( '必要な環境を確認できなかったため、インポートを中止しました。既存のサイトには変更を加えていません。', 'fullsite-installer' ) . '</p>';
			} else {
				echo '<p>' . esc_html__( '必要な環境を満たしていないため、インポートを中止しました。既存のサイトには変更を加えていません。', 'fullsite-installer' ) . '</p>';
			}
			// 理由は同じグループなので、1 つの段落の中で改行して並べる（フォルダが読めない理由と要件不足の理由は同時には出ない）
			echo '<p>' . implode( '<br>', array_map( 'esc_html', array_merge( $unreadable_errors, $requirement_errors ) ) ) . '</p>';
			// 削除できなかったときだけ、理由の直後で手動削除を案内する（削除 → 権限確認・更新 → 再インポートの順に読めるようにする）
			if ( $remove_failed ) {
				// translators: %s: 括弧で囲んだ、削除できなかったフォルダのパス（翻訳しない値）
				$remove_failed_notice = sprintf( esc_html__( '展開したファイル%sを削除できませんでした。もう一度インポートする前に、このフォルダを削除してください。', 'fullsite-installer' ), '<span style="display: inline-block; max-width: 100%; overflow-wrap: anywhere;">' . esc_html( '（' . self::getDisplayPath( $import_dir ) . '）' ) . '</span>' );
				echo '<p>' . $remove_failed_notice . '</p>';
			}
			if ( ! empty( $unreadable_errors ) ) {
				echo '<p>' . esc_html__( 'サーバーのフォルダの権限を確認してから、もう一度インポートしてください。', 'fullsite-installer' ) . '</p>';
			} else {
				echo '<p>' . esc_html__( '不足している WordPress・PHP を更新してから、もう一度インポートしてください。PHP のバージョンは、お使いのサーバーの管理画面から変更できます。', 'fullsite-installer' ) . '</p>';
			}
			echo '</div>';
			return;
		}

		// Table Prefix の取得
		$prefix_file = $import_dir . '/prefix.txt';
		$table_prefix = 'wp_'; // デフォルトのプレフィックス
		if ( file_exists( $prefix_file ) ) {
			// プレフィックスファイルが存在する場合、プレフィックスを取得
			$table_prefix = file_get_contents( $prefix_file );
			unlink( $prefix_file ); // プレフィックスファイルを削除
		}

		// SQL ファイルのインポート
		$sql_file = $import_dir . '/site-export.sql';
		if ( file_exists( $sql_file ) ) {

			// wp_options テーブルのエクスポート部分から siteurl と home の値を取得
			$old_site_url = self::getSiteurl( $sql_file, $table_prefix );
			$old_home_url = self::getHome( $sql_file, $table_prefix );

			// 既存テーブルの DROP
			$default_table_array = $wpdb->get_col( 'SHOW TABLES' );
			foreach ( $default_table_array as $table ) {
				// 指定プレフィックスのテーブルのみ DROP
				if ( strpos( $table, $wpdb->prefix ) !== 0 ) {
					continue;
				}

				// wp_users, wp_usermeta テーブルの DROP を除外
				$table_without_prefix = str_replace( $wpdb->prefix, 'wp_', $table );
				if ( in_array( $table_without_prefix, self::$skip_table_array ) ) {
					continue;
				}
				$wpdb->query( 'DROP TABLE IF EXISTS `' . $table . '`' );
			}

			// 新規テーブルの作成
			self::createTables( $sql_file, $table_prefix );

			// SQL ファイルを読み込みデータの INSERT を行う
			$handle = fopen( $sql_file, 'r' );
			if ( $handle ) {
				$create_table_flag = false;
				$insert_flag = false;
				$query = '';
				while ( ( $line = fgets( $handle ) ) !== false ) {
					if ( ! $create_table_flag && strpos( $line, 'CREATE TABLE `' . $table_prefix ) === 0 ) {
						$create_table_flag = true;
						continue;
					}
					if ( $create_table_flag && strpos( $line, ') ' ) === 0 ) {
						$create_table_flag = false;
						continue;
					}
					if ( $create_table_flag ) {
						continue;
					}

					// INSERT INTO の行をまとめる
					if ( strpos( $line, 'INSERT INTO ' ) === 0 ) {
						// INSERT 文が１行で終わる場合
						if ( strpos( $line, ";\n" ) !== false ) {
							// wp_users, wp_usermeta テーブルの INSERT 文を除外
							if ( strpos( $line, $table_prefix . 'users' ) !== false ) {
								continue;
							}
							if ( strpos( $line, $table_prefix . 'usermeta' ) !== false ) {
								continue;
							}
							$query = $line;
							$query = str_replace( 'INSERT INTO ' . $table_prefix, 'INSERT INTO ' . $wpdb->prefix, $query );
							$result = $wpdb->query( $query );
							$query = '';

						// INSERT 文が複数行にわたる場合
						} else {
							$insert_flag = true;
							$query = $line;
							continue;
						}
					}

					// INSERT 文が複数行にわたる場合
					if ( $insert_flag ) {
						// INSERT 文の終わりを検出
						if ( strpos( $line, ";\n" ) !== false ) {
							$query .= $line;

							// wp_users, wp_usermeta テーブルの INSERT 文を除外
							if ( strpos( $line, $table_prefix . 'users' ) === false
								&& strpos( $line, $table_prefix . 'usermeta' ) === false ) {
								$query = str_replace( 'INSERT INTO ' . $table_prefix, 'INSERT INTO ' . $wpdb->prefix, $query );
								$result = $wpdb->query( $query );
							}

							$query = '';
							$insert_flag = false;
						} else {
							$query .= $line;
						}
					}
				}
				fclose( $handle );
			}

			// Role のオプションを変更
			if ( $table_prefix != $wpdb->prefix ) {
				// wp_user_roles のオプション名を変更
				$query = 'UPDATE ' . $wpdb->prefix . 'options';
				$query .= ' SET option_name = "' . $wpdb->prefix . 'user_roles"';
				$query .= ' WHERE option_name = "' . $table_prefix . 'user_roles"';
				$result = $wpdb->query( $query );

				// wp_user_roles の値を取得して新しいオプションに追加
				$value = get_option( $wpdb->prefix . 'user_roles' );
				add_option( $table_prefix . 'user_roles', $value );
			}

			unlink( $sql_file ); // SQL ファイルを削除
		} else {
			echo '<div class="notice notice-error is-dismissible"><p>SQLファイルが見つかりません。</p></div>';
			return;
		}

		// 取り込み直後にキャッシュを消去し、途中終了する処理より先に初期化する。
		wp_cache_flush();
		$license_settings_reset = self::resetLicenseSettings();

		// wp_options テーブルの admin_email の値を更新
		$wpdb->update( $wpdb->options, [ 'option_value' => $admin_email ], [ 'option_name' => 'admin_email' ], [ '%s' ], '%s' );
		$wpdb->update( $wpdb->options, [ 'option_value' => '' ], [ 'option_name' => 'new_admin_email' ], [ '%s' ] );
		// 直接書き換えたサイト設定の古い値をキャッシュに残さない。
		wp_cache_flush();

		// 置換の途中で止まっても管理画面に入り直せるよう、先にアドレス設定を新 URL にしておく
		// この値は置換ループで書き換えられない（replaceTableValues が siteurl / home の行を除外する）
		self::updateSiteAddress( $site_url, $home_url, $old_site_url, $old_home_url );

		// 旧 URL から新 URL への置換表を作成（http / https・JSON エスケープ形を含む）
		$url_replace_map = self::buildUrlReplaceMap( $old_site_url, $old_home_url, $site_url, $home_url );

		// テーブルの一覧を取得
		$tables = $wpdb->get_results( 'SHOW TABLES', ARRAY_N );
		$failed_total = 0;
		foreach ( $tables as $table ) {
			$table_name = $table[ 0 ];
			if (strpos( $table_name, $wpdb->prefix ) !== 0) {
				continue; // プレフィックスが異なるテーブルはスキップ
			}
			$failed_total += self::replaceTableValues( $table_name, $url_replace_map );
		}
		if ( $failed_total > 0 ) {
			error_log( sprintf( 'fullsite-installer: URL の置換に失敗した行が合計 %d 件ありました。', $failed_total ) );
		}

		// wp_options テーブルの siteurl と home の値を念のため再設定
		self::updateSiteAddress( $site_url, $home_url, $old_site_url, $old_home_url );

		// wp-content 以下のファイルをインポート
		$content_dir = WP_CONTENT_DIR;
		$import_files = new \RecursiveIteratorIterator(
			new \RecursiveDirectoryIterator( $import_dir, \RecursiveDirectoryIterator::SKIP_DOTS ),
			\RecursiveIteratorIterator::LEAVES_ONLY
		);
		foreach ( $import_files as $file ) {
			if ( ! $file->isDir() ) {
				$file_path = $file->getRealPath();
				$relative_path = substr( $file_path, strlen( $import_dir ) + 1 );
				$target_path = $content_dir . '/' . $relative_path;

				if ( ! file_exists( dirname( $target_path ) ) ) {
					mkdir( dirname( $target_path ), 0755, true );
				}
				copy( $file_path, $target_path );
			}
		}

		// wp_posts の post_author を更新
		$result = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->posts} SET post_author = %d",
				$content_user_id
			)
		);

		if ( false === $result ) {
			echo '<div class="notice notice-error is-dismissible"><p>記事の Author 情報の更新に失敗しました。</p></div>';
			if ( ! $license_settings_reset ) {
				self::displayLicenseResetWarning();
			}
			return;
		}

		// サイト名を更新
		$result = update_option( 'blogname', '' );
		$result = update_option( 'blogname', $site_name );

		// キャッシュのクリア
		wp_cache_flush();

		// 古い WordPress で作られたデモの db_version を、取り込み先の WordPress 本体の版にそろえる
		// ライセンスキー保存・プラグイン有効化より前に行い、更新処理がそれらの保存値を書き換えないようにする
		self::upgradeDatabaseIfOutdated();

		// 各製品のライセンスキーの保存
		// 隠しフィールド名は import-form.php 側と同じ 'vkfsi_' . field の規則で導出する
		// （既存の Vektor Passport 用フィールド名 vkfsi_license_key_vektor_passport はこの規則のまま維持している）
		foreach ( self::$license_key_fields as $slot => $license_key_field ) {
			// インポート後に保存先を持たない区分（サイトライセンス等）はスキップ
			if ( empty( $license_key_field[ 'key_options' ] ) ) {
				continue;
			}

			$hidden_field_name = 'vkfsi_' . $license_key_field[ 'field' ];
			if ( empty( $_POST[ $hidden_field_name ] ) ) {
				continue;
			}
			$license_key_value = sanitize_text_field( wp_unslash( $_POST[ $hidden_field_name ] ) );

			foreach ( $license_key_field[ 'key_options' ] as $key_option ) {
				if ( is_array( $key_option ) ) {
					// 配列の中の1要素として保存する製品（例: VK Blocks Pro）
					// option / sub_key のどちらかが欠けている定義は書き込み先が特定できないためスキップする
					// （$options[ null ] のような意図しないキーへ静かに書き込むことを防ぐ）
					if ( ! isset( $key_option[ 'option' ], $key_option[ 'sub_key' ] ) ) {
						continue;
					}
					$options = get_option( $key_option[ 'option' ] );
					if ( ! is_array( $options ) ) {
						$options = array();
					}
					$options[ $key_option[ 'sub_key' ] ] = $license_key_value;
					update_option( $key_option[ 'option' ], $options );
				} else {
					// オプションへ直接保存する製品
					update_option( $key_option, $license_key_value );
				}
			}
		}

		// プラグインを有効化
		$activate_plugins = array( 'vk-fullsite-installer', 'vk-fullsite-installer-beta-tester' );
		foreach ( $activate_plugins as $plugin ) {
			activate_plugins( $plugin . '/' . $plugin . '.php' );
		}

		// ZIP ファイル用のディレクトリを削除
		self::removeDirectory( $import_dir );

		// サイトデータのカウントアップ
		$site_code = isset( $_POST[ 'vkfsi_code' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'vkfsi_code' ] ) ) : '';
		$api_url = add_query_arg( 'code', $site_code, apply_filters( 'vkfsi_sites_counter_api_url', SITES_COUNTER_API_URL ) );
		$response = wp_remote_get( $api_url );

		// リダイレクト URL をフィルタリング
		$url = admin_url( 'options-general.php?page=vk-fullsite-installer&imported=true' );
		$url = apply_filters( 'vkfsi_redirect_url', $url );
		if ( ! $license_settings_reset ) {
			$url = add_query_arg( 'license_settings_warning', '1', $url );
		}

		// インポートが完了したら、リダイレクトして完了ページを表示
		wp_redirect( $url );
		exit;
	}

	/**
	 * wp_options テーブルのエクスポート部分から siteurl の値を取得
	 * @param string $file SQL ファイルのパス
	 * @param string $prefix テーブルのプレフィックス
	 * @return string siteurl の値
	 */
	public static function getSiteurl( $file, $prefix ) {
		$value = '';

		$pattern = '/INSERT INTO ' . $prefix . 'options VALUES\(\'\d+\',\'siteurl\',\'(.*?)\'/';

		$handle = fopen( $file, 'r' );
		if ( $handle ) {
			while ( ( $line = fgets( $handle ) ) !== false ) {
				if ( preg_match( $pattern, $line, $matches ) ) {
					$value = $matches[1];
					break;
				}
			}
			fclose( $handle );
		}

		return $value;
	}

	/**
	 * wp_options テーブルのエクスポート部分から home の値を取得
	 * @param string $file SQL ファイルのパス
	 * @param string $prefix テーブルのプレフィックス
	 * @return string home の値
	 */
	public static function getHome( $file, $prefix ) {
		$value = '';

		$pattern = '/INSERT INTO ' . $prefix . 'options VALUES\(\'\d+\',\'home\',\'(.*?)\'/';

		$handle = fopen( $file, 'r' );
		if ( $handle ) {
			while ( ( $line = fgets( $handle ) ) !== false ) {
				if ( preg_match( $pattern, $line, $matches ) ) {
					$value = $matches[1];
					break;
				}
			}
			fclose( $handle );
		}

		return $value;
	}

	/**
	 * 新規テーブルの作成
	 * @param string $file SQL ファイルのパス
	 */
	public static function createTables( $file, $prefix ) {
		global $wpdb;

		// ファイルから CREATE TABLE の行を取得
		$handle = fopen( $file, 'r' );
		if ( $handle ) {
			$create_table_flag = false;
			$skip_flag = false;
			$query = '';
			while ( ( $line = fgets( $handle ) ) !== false ) {
				// デフォルトテーブルの CREATE TABLE の行をスキップ
				if ( preg_match( '/CREATE TABLE `' . $prefix . '([a-zA-Z0-9_]+)`/', $line, $matches ) ) {
					if ( in_array( $prefix . $matches[1], self::$skip_table_array ) ) {
						$skip_flag = true;
					} else {
						$skip_flag = false;
					}
					$create_table_flag = true;
				}

				if ( $skip_flag && strpos( $line, ') ' ) === 0 ) {
					$skip_flag = false;
					$create_table_flag = false;
					continue;
				}

				if ( ! $skip_flag && $create_table_flag ) {
					$query .= $line;

					if ( strpos( $line, ') ' ) === 0 ) {
						try {
							// テーブル名を置換してクエリを実行
							$query = str_replace( 'CREATE TABLE `' . $prefix, 'CREATE TABLE IF NOT EXISTS `' . $wpdb->prefix, $query );
							$wpdb->query( $query );
						} catch ( Exception $e ) {
							fclose( $handle );
							return;
						}
						$create_table_flag = false;
						$skip_flag = false;
						$query = '';
					}
				}
			}
			fclose( $handle );
		}
	}

	/**
	 * wp_options テーブルの siteurl と home を新しい値に更新
	 *
	 * 旧 URL が両方取れているときだけ更新する。更新後にキャッシュを消去する。
	 *
	 * @param string $site_url     新 WordPress アドレス
	 * @param string $home_url     新サイトアドレス
	 * @param string $old_site_url 旧 WordPress アドレス
	 * @param string $old_home_url 旧サイトアドレス
	 * @return void
	 */
	private static function updateSiteAddress( $site_url, $home_url, $old_site_url, $old_home_url ) {
		global $wpdb;

		if ( $old_site_url == '' || $old_home_url == '' ) {
			return;
		}
		$wpdb->update( $wpdb->options, [ 'option_value' => $site_url ], [ 'option_name' => 'siteurl' ], [ '%s' ], '%s' );
		$wpdb->update( $wpdb->options, [ 'option_value' => $home_url ], [ 'option_name' => 'home' ], [ '%s' ], '%s' );
		wp_cache_flush();
	}

	/**
	 * URL の置換表を作成
	 *
	 * 旧 URL それぞれの http:// 形・https:// 形と、JSON エスケープ形（/ が \/ になった形）を
	 * キーにし、対応する新 URL を値にする。旧・新とも末尾の / は除く。
	 * 同じキーになる場合は先に渡した方（サイトアドレス）を優先する。
	 * 旧 URL が空、または http(s):// で始まらない組は対象外。
	 *
	 * @param string $old_site_url 旧 WordPress アドレス
	 * @param string $old_home_url 旧サイトアドレス
	 * @param string $new_site_url 新 WordPress アドレス
	 * @param string $new_home_url 新サイトアドレス
	 * @return array<string,string> 置換前の文字列 => 置換後の文字列
	 */
	public static function buildUrlReplaceMap( $old_site_url, $old_home_url, $new_site_url, $new_home_url ) {
		$map   = array();
		$pairs = array(
			array( $old_site_url, $new_site_url ),
			array( $old_home_url, $new_home_url ),
		);

		foreach ( $pairs as $pair ) {
			$old = rtrim( (string) $pair[0], '/' );
			$new = rtrim( (string) $pair[1], '/' );
			if ( ! preg_match( '#^https?://(.+)$#i', $old, $matches ) ) {
				continue;
			}
			$old_without_scheme = $matches[1];

			// http:// 形と https:// 形に加え、SQL から取得した元の表記（scheme が大文字の場合など）もキーにする
			$from_candidates = array( 'http://' . $old_without_scheme, 'https://' . $old_without_scheme, $old );
			foreach ( $from_candidates as $from ) {
				if ( ! isset( $map[ $from ] ) ) {
					$map[ $from ] = $new;
				}
				// JSON エスケープ形
				$escaped_from = str_replace( '/', '\/', $from );
				if ( ! isset( $map[ $escaped_from ] ) ) {
					$map[ $escaped_from ] = str_replace( '/', '\/', $new );
				}
			}
		}

		return $map;
	}

	/**
	 * 既存テーブルの値を置換
	 *
	 * 置換表のキーを含む値だけを置換し、値が変わった行の変わったカラムだけを UPDATE する。
	 * 主キーのあるテーブルは主キーで行を特定し、無いテーブルは全カラムの一致で特定する。
	 * wp_options の siteurl と home の行は対象外。
	 * 失敗した行はテーブル名と主キーを error_log に出す。
	 *
	 * @param string $table_name テーブル名
	 * @param array<string,string> $replace_map 置換表（buildUrlReplaceMap の戻り値）
	 * @return int 更新に失敗した行の数
	 */
	public static function replaceTableValues( $table_name, $replace_map ) {
		global $wpdb;

		$failed_count = 0;
		if ( empty( $replace_map ) ) {
			return $failed_count;
		}

		// 主キーのカラム名を取得（複合主キーは順序どおり）
		$key_rows = $wpdb->get_results( "SHOW KEYS FROM `$table_name` WHERE Key_name = 'PRIMARY'", ARRAY_A );
		usort(
			$key_rows,
			function ( $a, $b ) {
				return (int) $a['Seq_in_index'] - (int) $b['Seq_in_index'];
			}
		);
		$primary_columns = array_column( $key_rows, 'Column_name' );

		$rows = $wpdb->get_results( "SELECT * FROM `$table_name`", ARRAY_A );
		foreach ( $rows as $row ) {
			// siteurl と home は updateSiteAddress が設定済みのため、二重置換を避けて対象から外す
			if ( $table_name === $wpdb->options && isset( $row['option_name'] ) && in_array( $row['option_name'], array( 'siteurl', 'home' ), true ) ) {
				continue;
			}
			// 置換表のキーを含む値だけを置換し、変わったカラムを集める
			$changed_values = array();
			foreach ( $row as $column => $value ) {
				if ( ! self::containsReplaceKey( $value, $replace_map ) ) {
					continue;
				}
				$replaced_value = self::recursiveUnserializeReplace( $replace_map, $value );
				if ( $replaced_value !== $value ) {
					$changed_values[ $column ] = $replaced_value;
				}
			}
			if ( empty( $changed_values ) ) {
				continue;
			}

			// 行の特定条件（主キーがあれば主キーのみ）
			$where = $row;
			if ( ! empty( $primary_columns ) ) {
				$where = array_intersect_key( $row, array_flip( $primary_columns ) );
			}

			$result = $wpdb->update( $table_name, $changed_values, $where );
			if ( false === $result || ( 0 === $result && ! empty( $primary_columns ) ) ) {
				++$failed_count;
				$primary_key_text = empty( $primary_columns ) ? '（主キーなし）' : wp_json_encode( $where );
				error_log( sprintf( 'fullsite-installer: URL の置換に失敗しました。テーブル: %s 主キー: %s', $table_name, $primary_key_text ) );
			}
		}

		return $failed_count;
	}

	/**
	 * 値が置換表のキーを含むか判定
	 *
	 * @param mixed $value 判定する値
	 * @param array<string,string> $replace_map 置換表
	 * @return bool 文字列で、いずれかのキーを含む場合 true
	 */
	public static function containsReplaceKey( $value, $replace_map ) {
		if ( ! is_string( $value ) || '' === $value ) {
			return false;
		}
		foreach ( array_keys( $replace_map ) as $key ) {
			if ( false !== strpos( $value, $key ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * 再帰的にデータを置換
	 * @param array<string,string> $replace_map 置換表（置換前の文字列 => 置換後の文字列）。strtr で1回だけ置換する
	 * @param mixed $data 置換対象のデータ
	 * @param bool $serialised データがシリアライズされているかどうか
	 * @return mixed 置換後のデータ
	 */
	public static function recursiveUnserializeReplace( $replace_map, $data, $serialised = false ) {

		// 旧 Serializable 形式（C:）のオブジェクトは allowed_classes => false で展開すると中身が失われるため、
		// 展開せず元の値のまま返す（この値の中の URL は置換されない。文字列値の誤検知も同じく安全側に倒れる）。
		// 外側のシリアライズ文字列を展開した後の再帰呼び出し（$serialised が true）では、
		// 外側の文字列シリアライズ形式を失わないよう、再度シリアライズして返す。
		if ( is_string( $data ) && preg_match( '/(^|[;{}])C:\d+:"/', $data ) ) {
			return $serialised ? serialize( $data ) : $data;
		}

		try {
			if ( is_string( $data ) && ( $unserialized = @unserialize( $data, array( 'allowed_classes' => false ) ) ) !== false ) {
				$data = self::recursiveUnserializeReplace( $replace_map, $unserialized, true );
			} elseif ( is_array( $data ) ) {
				$_tmp = array( );
				foreach ( $data as $key => $value ) {
					$_tmp[ $key ] = self::recursiveUnserializeReplace( $replace_map, $value, false );
				}

				$data = $_tmp;
				unset( $_tmp );
			} else {
				if ( is_string( $data ) )
					$data = strtr( $data, $replace_map );
			}

			if ( $serialised )
				return serialize( $data );

		} catch( Exception $error ) {
		}

		return $data;
	}

	/**
	 * 展開先ディレクトリ内のテーマ・プラグインが要求する必要バージョンを集める
	 *
	 * plugins/ と themes/ の直下を対象にする（mu-plugins/ は対象外）。
	 *
	 * @param string $import_dir 展開先ディレクトリのパス
	 * @return array[] 要素は array( 'name' => 名前, 'requires_wp' => 必要な WordPress バージョン, 'requires_php' => 必要な PHP バージョン )。値が無い項目は空文字
	 */
	public static function collectRequirements( $import_dir ) {
		$import_dir   = rtrim( $import_dir, '/' );
		$requirements = array();

		// プラグイン（フォルダ内のメインファイル、または plugins/ 直下の 1 ファイルだけのプラグイン）
		$plugins_dir = $import_dir . '/plugins';
		foreach ( self::listDirectory( $plugins_dir ) as $entry ) {
			$path = $plugins_dir . '/' . $entry;
			if ( is_dir( $path ) ) {
				foreach ( self::listDirectory( $path ) as $file ) {
					if ( '.php' !== substr( $file, -4 ) || ! is_file( $path . '/' . $file ) ) {
						continue;
					}
					$requirement = self::readRequirements( $path . '/' . $file, 'Plugin Name', self::findReadme( $path ) );
					if ( $requirement ) {
						$requirements[] = $requirement;
					}
				}
			} elseif ( is_file( $path ) && '.php' === substr( $entry, -4 ) ) {
				$requirement = self::readRequirements( $path, 'Plugin Name', '' );
				if ( $requirement ) {
					$requirements[] = $requirement;
				}
			}
		}

		// テーマ（style.css のヘッダーのみ。WordPress 本体のテーマ有効化時の確認に合わせ、readme.txt は見ない）
		$themes_dir = $import_dir . '/themes';
		foreach ( self::listDirectory( $themes_dir ) as $entry ) {
			$path = $themes_dir . '/' . $entry;
			if ( is_dir( $path ) && is_file( $path . '/style.css' ) ) {
				$requirement = self::readRequirements( $path . '/style.css', 'Theme Name', '' );
				if ( $requirement ) {
					$requirements[] = $requirement;
				}
			}
		}

		return $requirements;
	}

	/**
	 * 保存された db_version が WordPress 本体の版（$wp_db_version）より古いときだけ、データベースを本体の版に更新する
	 *
	 * 取り込んだデータベースは db_version もエクスポート元の値になるため、そのままだと管理画面が「データベースの更新が必要です」の画面へ回す。
	 * 同じ版・新しい版のときは何もしない。wp_upgrade() は戻り値を返さないため、失敗しても取り込みは続ける。
	 * 保存値はキャッシュ経由で読むため、呼ぶ前に wp_cache_flush() で取り込み直後のキャッシュを消しておくこと。
	 *
	 * @return bool wp_upgrade() を呼んだとき true、呼ばなかったとき false
	 */
	public static function upgradeDatabaseIfOutdated() {
		global $wp_db_version;

		// 保存された db_version と本体の版を比べる
		$stored_db_version = (int) get_option( 'db_version' );
		if ( $stored_db_version >= (int) $wp_db_version ) {
			return false;
		}

		// 本体の版にそろえる
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		wp_upgrade();

		return true;
	}

	/**
	 * 展開先の plugins/・themes/ とその直下のフォルダのうち、存在するのに読み取れないものを理由の文言にして返す
	 *
	 * collectRequirements() は読めないフォルダを「要件なし」として扱うため、呼び出し側でこれを先に確認する。
	 * 存在しないフォルダは対象にしない（従来どおり要件なし）。戻り値は出力用に安全化していないため、表示するときは esc_html() 等を通すこと。
	 *
	 * @param string $import_dir 展開先ディレクトリのパス
	 * @return string[] 理由の文言（読み取れないフォルダごとに 1 件）。すべて読めれば空配列
	 */
	public static function getUnreadableDirectoryErrors( $import_dir ) {
		$import_dir = rtrim( $import_dir, '/' );
		$errors     = array();

		foreach ( array( 'plugins', 'themes' ) as $type ) {
			$type_dir = $import_dir . '/' . $type;
			if ( ! is_dir( $type_dir ) ) {
				continue;
			}
			$entries = self::scanDirectory( $type_dir );
			if ( false === $entries ) {
				$errors[] = self::formatUnreadableDirectoryError( $type );
				continue;
			}
			// 個別のテーマ・プラグインのフォルダ
			foreach ( $entries as $entry ) {
				if ( is_dir( $type_dir . '/' . $entry ) && false === self::scanDirectory( $type_dir . '/' . $entry ) ) {
					$errors[] = self::formatUnreadableDirectoryError( $type . '/' . $entry );
				}
			}
		}

		return $errors;
	}

	/**
	 * 読み取れないフォルダの理由の文言を作る
	 *
	 * @param string $relative_path 展開先ディレクトリからの相対パス
	 * @return string 理由の文言
	 */
	private static function formatUnreadableDirectoryError( $relative_path ) {
		return sprintf(
			/* translators: %s: folder path */
			__( 'テーマ・プラグインのフォルダ（%s）を読み取れなかったため、必要な WordPress・PHP のバージョンを確認できませんでした。', 'fullsite-installer' ),
			$relative_path
		);
	}

	/**
	 * ディレクトリ直下のエントリ名を返す（読めない場合は false）
	 *
	 * @param string $dir ディレクトリのパス
	 * @return string[]|false エントリ名の配列。読み取れなければ false
	 */
	private static function scanDirectory( $dir ) {
		$entries = @scandir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- 読めない場合は false を返して呼び出し側で扱う
		if ( false === $entries ) {
			return false;
		}
		return array_values( array_diff( $entries, array( '.', '..' ) ) );
	}

	/**
	 * ディレクトリ直下のエントリ名を返す（存在しない・読めない場合は空配列）
	 *
	 * @param string $dir ディレクトリのパス
	 * @return string[] エントリ名の配列
	 */
	private static function listDirectory( $dir ) {
		if ( ! is_dir( $dir ) ) {
			return array();
		}
		$entries = self::scanDirectory( $dir );
		return false === $entries ? array() : $entries;
	}

	/**
	 * ディレクトリ直下の readme.txt のパスを返す
	 *
	 * @param string $dir ディレクトリのパス
	 * @return string readme.txt のパス。無ければ空文字
	 */
	private static function findReadme( $dir ) {
		foreach ( array( 'readme.txt', 'README.txt' ) as $name ) {
			if ( is_file( $dir . '/' . $name ) ) {
				return $dir . '/' . $name;
			}
		}
		return '';
	}

	/**
	 * 1 つのテーマ・プラグインの必要バージョンを読み取る
	 *
	 * 項目ごとに、メインファイルのヘッダーに無いときだけ readme.txt の値を使う。
	 *
	 * @param string $main_file   メインファイル（プラグインの PHP ファイルまたは style.css）のパス
	 * @param string $name_header 名前のヘッダー名（'Plugin Name' または 'Theme Name'）
	 * @param string $readme_file readme.txt のパス（無ければ空文字）
	 * @return array|null collectRequirements() の要素。名前のヘッダーが無い（テーマ・プラグインではない）場合は null
	 */
	private static function readRequirements( $main_file, $name_header, $readme_file ) {
		$headers = array(
			'name'         => $name_header,
			'requires_wp'  => 'Requires at least',
			'requires_php' => 'Requires PHP',
		);
		$data = get_file_data( $main_file, $headers );
		if ( '' === trim( $data['name'] ) ) {
			return null;
		}

		// ヘッダーに無い項目だけ readme.txt で補う
		$requires_wp  = trim( $data['requires_wp'] );
		$requires_php = trim( $data['requires_php'] );
		if ( '' !== $readme_file && ( '' === $requires_wp || '' === $requires_php ) ) {
			$readme = get_file_data( $readme_file, array_diff_key( $headers, array( 'name' => '' ) ) );
			if ( '' === $requires_wp ) {
				$requires_wp = trim( $readme['requires_wp'] );
			}
			if ( '' === $requires_php ) {
				$requires_php = trim( $readme['requires_php'] );
			}
		}

		return array(
			'name'         => trim( $data['name'] ),
			'requires_wp'  => $requires_wp,
			'requires_php' => $requires_php,
		);
	}

	/**
	 * collectRequirements() の結果から、WordPress・PHP それぞれの最大の必要バージョンを求める
	 *
	 * @param array[] $requirements collectRequirements() の戻り値
	 * @return array array( 'wp' => array( 'version' => 最大の必要バージョン, 'name' => 要求している名前 ), 'php' => 同左 )。要求が無い項目は version が空文字
	 */
	public static function getMaxRequirements( $requirements ) {
		$max = array(
			'wp'  => array( 'version' => '', 'name' => '' ),
			'php' => array( 'version' => '', 'name' => '' ),
		);
		foreach ( $requirements as $requirement ) {
			foreach ( array( 'wp' => 'requires_wp', 'php' => 'requires_php' ) as $key => $field ) {
				$version = isset( $requirement[ $field ] ) ? $requirement[ $field ] : '';
				if ( '' !== $version && ( '' === $max[ $key ]['version'] || version_compare( $version, $max[ $key ]['version'], '>' ) ) ) {
					$max[ $key ] = array( 'version' => $version, 'name' => $requirement['name'] );
				}
			}
		}
		return $max;
	}

	/**
	 * 通知に表示するフォルダの場所を返す
	 *
	 * ABSPATH の中にあれば ABSPATH からの相対表記（例: wp-content/vk-fullsite-installer）、外にあれば正規化したフルパスを返す。
	 * 戻り値は出力用に安全化していないため、表示するときは esc_html() 等を通すこと。
	 *
	 * @param string $path 表示したいフォルダのパス
	 * @return string 表示用の場所
	 */
	public static function getDisplayPath( $path ) {
		// 区切り文字を揃え、末尾スラッシュの有無に左右されないよう末尾は常に 1 つ付けて比較する
		$normalized_path = trailingslashit( wp_normalize_path( $path ) );
		$normalized_abspath = trailingslashit( wp_normalize_path( ABSPATH ) );

		// 区切り文字まで含めて前方一致を見る（/var/www/html2 を /var/www/html の中と誤判定しない）
		if ( 0 === strpos( $normalized_path, $normalized_abspath ) ) {
			$relative_path = untrailingslashit( substr( $normalized_path, strlen( $normalized_abspath ) ) );
			// ABSPATH そのものを指すときは相対表記が空になるため、フルパスを返す
			if ( '' !== $relative_path ) {
				return $relative_path;
			}
		}

		// ABSPATH の外はフルパスで返す
		return untrailingslashit( $normalized_path );
	}

	/**
	 * 必要バージョンを現在の環境が満たしていない理由を返す
	 *
	 * 戻り値は出力用に安全化していないため、表示するときは esc_html() 等を通すこと。
	 *
	 * @param array $max_requirements getMaxRequirements() の戻り値
	 * @return string[] 理由の文言（WordPress・PHP の両方が足りなければ両方）。満たしていれば空配列
	 */
	public static function getRequirementErrors( $max_requirements ) {
		$errors = array();

		if ( '' !== $max_requirements['wp']['version'] && ! is_wp_version_compatible( $max_requirements['wp']['version'] ) ) {
			$errors[] = sprintf(
				/* translators: 1: required WordPress version, 2: current WordPress version, 3: theme or plugin name */
				__( 'WordPress %1$s 以上が必要です。現在の WordPress は %2$s です（%3$s が要求しています）。', 'fullsite-installer' ),
				$max_requirements['wp']['version'],
				$GLOBALS['wp_version'],
				$max_requirements['wp']['name']
			);
		}

		if ( '' !== $max_requirements['php']['version'] && ! is_php_version_compatible( $max_requirements['php']['version'] ) ) {
			$errors[] = sprintf(
				/* translators: 1: required PHP version, 2: current PHP version, 3: theme or plugin name */
				__( 'PHP %1$s 以上が必要です。現在の PHP は %2$s です（%3$s が要求しています）。', 'fullsite-installer' ),
				$max_requirements['php']['version'],
				PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION,
				$max_requirements['php']['name']
			);
		}

		return $errors;
	}

	/**
	 * sites.json のバージョン値を、表示・比較に使える文字列へ整える
	 *
	 * 外部データのため、文字列以外（数値・配列・null など）と、数字とドット以外を含む値、
	 * 形が「1.2」「1.2.3」「1」以外の値は無いものとして扱う（空文字を返す）。
	 * 前後の空白は取り除く。戻り値は数字とドットだけだが、出力時は念のためエスケープすること。
	 *
	 * @param mixed $value sites.json の requires_wp / requires_php / source_wp_version の値
	 * @return string 整えたバージョン。使えない値は空文字
	 */
	public static function normalizeSiteVersion( $value ) {
		if ( ! is_string( $value ) ) {
			return '';
		}

		$value = trim( $value );

		if ( ! preg_match( '/^\d+(\.\d+){0,2}$/', $value ) ) {
			return '';
		}

		return $value;
	}

	/**
	 * デモサイトの動作環境（必要な WordPress・PHP）と、今の環境で使えない理由・警告を返す
	 *
	 * 比較は is_wp_version_compatible() / is_php_version_compatible() で行う。
	 * 項目が無い・空・不正な値は、制限なしとして扱う（古いデータは従来どおり）。
	 * 理由が1つでもあるときは警告を出さない（理由が出ているカードに警告を重ねない）。
	 * 文言は出力用に安全化していないため、表示するときは esc_html() 等を通すこと。
	 *
	 * @param array $site sites.json の1サイト分
	 * @return array {
	 *     @type string $requires_wp  必要な WordPress のバージョン。無ければ空文字
	 *     @type string $requires_php 必要な PHP のバージョン。無ければ空文字
	 *     @type array  $errors       使えない理由。各要素は array( 'type' => 'wp'|'php', 'message' => 文言 )。満たしていれば空配列
	 *     @type string $warning      更新推奨の警告文。出さないときは空文字
	 * }
	 */
	public static function getSiteRequirementStatus( $site ) {
		$site = is_array( $site ) ? $site : array();

		$requires_wp       = self::normalizeSiteVersion( isset( $site['requires_wp'] ) ? $site['requires_wp'] : '' );
		$requires_php      = self::normalizeSiteVersion( isset( $site['requires_php'] ) ? $site['requires_php'] : '' );
		$source_wp_version = self::normalizeSiteVersion( isset( $site['source_wp_version'] ) ? $site['source_wp_version'] : '' );

		// 必要バージョンを満たしていない理由を集める
		$errors = array();

		if ( '' !== $requires_wp && ! is_wp_version_compatible( $requires_wp ) ) {
			$errors[] = array(
				'type'    => 'wp',
				'message' => sprintf(
					/* translators: 1: required WordPress version, 2: current WordPress version */
					__( 'WordPress %1$s 以上が必要です。現在の WordPress は %2$s です。', 'fullsite-installer' ),
					$requires_wp,
					$GLOBALS['wp_version']
				),
			);
		}

		if ( '' !== $requires_php && ! is_php_version_compatible( $requires_php ) ) {
			$errors[] = array(
				'type'    => 'php',
				'message' => sprintf(
					/* translators: 1: required PHP version, 2: current PHP version */
					__( 'PHP %1$s 以上が必要です。現在の PHP は %2$s です。', 'fullsite-installer' ),
					$requires_php,
					PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION . '.' . PHP_RELEASE_VERSION
				),
			);
		}

		// 要件は満たすが、データの作成元より古い WordPress のときだけ警告する
		$warning = '';

		if ( empty( $errors ) && '' !== $source_wp_version && ! is_wp_version_compatible( $source_wp_version ) ) {
			$warning = sprintf(
				/* translators: %s: WordPress version the data was created with */
				__( 'このデータは WordPress %s で作成されています。最新版への更新を推奨します。', 'fullsite-installer' ),
				$source_wp_version
			);
		}

		return array(
			'requires_wp'  => $requires_wp,
			'requires_php' => $requires_php,
			'errors'       => $errors,
			'warning'      => $warning,
		);
	}

	/**
	 * 再帰的にディレクトリを削除する
	 * @param string $dir 削除するディレクトリのパス
	 * @return bool 成功した場合は true、失敗した場合は false
	 */
	public static function removeDirectory( $dir ) {
		// これより下位のディレクトリのみ対象とする
		$parent_dir = WP_CONTENT_DIR . '/vk-fullsite-installer/';

		// 親ディレクトリより下位のディレクトリのみ削除する
		if ( strpos( $dir, $parent_dir ) !== 0 && $dir != rtrim( $parent_dir, '/' ) ) {
			return;
		}

		// シンボリックリンクはリンク自体だけを削除し、参照先はたどらない
		if ( is_link( $dir ) ) {
			return unlink( $dir );
		}

		// 読み取れないフォルダは中身を消せないため、致命的エラーにせず失敗として返す
		$files = self::scanDirectory( $dir );
		if ( false === $files ) {
			return false;
		}
		foreach ($files as $file) {
			$path = $dir . '/' . $file;
			// シンボリックリンクかディレクトリかファイルかによって処理を分ける（リンクの判定を先に行うこと）
			if ( is_link( $path ) ) {
				// シンボリックリンクならリンク自体を削除
				unlink( $path );
			} else if ( is_dir( $path ) ) {
				// ディレクトリなら再度同じ関数を呼び出す
				self::removeDirectory( $path );
			} else if ( is_file( $path ) ) {
				// ファイルなら削除
				unlink( $path );
			}
		}
		// 指定したディレクトリを削除
		return rmdir( $dir );
	}

	/**
	 * サイトコードに一致するデモサイトの license_type を求める
	 *
	 * @param array  $sites     サイト一覧（sites.json をデコードした配列）
	 * @param string $site_code 検索対象のサイトコード
	 * @return string 一致するサイトが見つかればその license_type、見つからなければ空文字
	 */
	private static function findLicenseTypeBySiteCode( $sites, $site_code ) {
		foreach ( $sites as $site ) {
			if ( isset( $site[ 'site_code' ] ) && $site_code === $site[ 'site_code' ] ) {
				return isset( $site[ 'license_type' ] ) ? $site[ 'license_type' ] : '';
			}
		}
		// 一致するサイトが無い場合は空文字を返す。
		// 空文字は license_types のどの一覧にも含まれないため、呼び出し側ではどのスロットも該当しない扱いになる
		return '';
	}

	/**
	 * Display the site list page.
	 */
	public static function displaySiteListPage() {

		// API から sites.json を取得
		$sites_api = apply_filters( 'vkfsi_sites_api_url', SITES_JSON_API_URL );

		// 自分（この画面）が対応しているライセンス区分の一覧を送る
		// 新しい区分のデモサイトが古いバージョンの画面に出てしまうのを防ぐため
		$sites_api = add_query_arg(
			'supported_license_types',
			implode( ',', array_keys( self::$license_type_name_array ) ),
			$sites_api
		);

		$response = wp_remote_get( $sites_api );
		$sites_json = wp_remote_retrieve_body( $response );

		// JSON デコード
		// json_last_error() は構文エラーしか見ないため、API が null や 123 のような
		// 有効なスカラー JSON を返した場合は $sites が配列にならない
		$sites = json_decode( $sites_json, true );

		// ここでの配列チェックは、この後の apply_filters( 'vkfsi_sites', $sites ) の
		// コールバックに配列以外を渡さないため。フィルタへ渡す値の型はフィルタを
		// 呼び出す側（ここ）の責務であり、フィルタを実装する側に配列以外への
		// 防御を強いるのは筋が違うため、呼び出し前のこの位置で確認する
		if ( json_last_error() !== JSON_ERROR_NONE || ! is_array( $sites ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>sites.json ファイルの読み込みに失敗しました。</p></div>';
			return;
		}

		// sites.json ファイルの内容をフィルタリング
		$sites = apply_filters( 'vkfsi_sites', $sites );

		// ここでの配列チェックは、フィルタが配列以外を返した場合に、この後の
		// foreach ( $sites as $site )（findLicenseTypeBySiteCode() や site-list.php 内）を
		// 守るため
		if ( ! is_array( $sites ) ) {
			echo '<div class="notice notice-error is-dismissible"><p>sites.json ファイルの読み込みに失敗しました。</p></div>';
			return;
		}

		// タイトル画像
		$titleImage = self::getSvgImageTag( __DIR__ . '/assets/images/admin.svg', 'VK FullSite Installer 設定' );

		// 入力されたライセンスキーを格納する配列（キーは self::$license_key_fields のスロット名）
		// ただし、認証が失敗した場合は空文字にセットする
		$license_keys = array();
		foreach ( self::$license_key_fields as $slot => $license_key_field ) {
			$license_keys[ $slot ] = '';
		}

		// 処理対象のサイトコード
		$site_code = '';

		// データダウンロード URL
		// 認証が通れば、認証サーバーが返してくる
		$data_url = '';

		// 選択中のサイトの license_type。
		// A の対応: 画面に出ていない（＝この区分の license_types に該当しない）スロットを
		// $_POST から読んだり認証結果で操作したりしないよう、対象を絞り込むために使う。
		// サイトコードがどのサイトにも一致しない場合は空文字のままとなり、
		// 空文字は license_types のどの一覧にも含まれないため、どのスロットも該当しない扱いになる
		$selected_license_type = '';

		// 各ライセンスキー用のエラーフラグ（キーは self::$license_key_fields のスロット名）
		// true なら入力値に問題があるので、エラーメッセージを表示する
		$error_flags = array();
		foreach ( self::$license_key_fields as $slot => $license_key_field ) {
			$error_flags[ $slot ] = false;
		}

		// いずれかの「保存」ボタンが押されていれば、ライセンス認証を行う
		$save_button_pressed = false;
		foreach ( self::$license_key_fields as $slot => $license_key_field ) {
			if ( isset( $_POST[ $license_key_field[ 'save_button' ] ] ) ) {
				$save_button_pressed = true;
				break;
			}
		}

		if ( $save_button_pressed ) {

			if ( ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Sorry, you are not allowed to do this action.', 'default' ) );
			}
			if ( ! isset( $_POST[ 'vkfsi_license_nonce' ] ) || ! wp_verify_nonce( $_POST[ 'vkfsi_license_nonce' ], 'vkfsi_license_action' ) ) {
				wp_die( esc_html__( 'Invalid request.', 'default' ) );
			}

			// サイトコードの取得
			$site_code = isset( $_POST[ 'vkfsi_code' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'vkfsi_code' ] ) ) : '';

			// 選択中のサイトの区分を、一覧取得済みの $sites から引く
			$selected_license_type = self::findLicenseTypeBySiteCode( $sites, $site_code );

			// R5 の対応: 画面の描画と送信の間に一覧から該当サイトが消えた等で、
			// サイトコードがどのサイトにも一致しない場合（$selected_license_type が空文字のまま）。
			// この場合は入力したキーがすべて意味を持たないため、認証 API を呼ばずに通知だけ出す。
			// return はせず、後続の一覧表示は行う（利用者が別のサイトを選び直せるようにするため）
			if ( '' === $selected_license_type ) {
				echo '<div class="notice notice-error is-dismissible"><p>対象のデモサイトが見つかりませんでした。下の一覧から選び直してください。</p></div>';
			} else {

				// ライセンス認証 URL
				$license_check_url = apply_filters( 'vkfsi_license_check_url', LICENSE_CHECK_API_URL );

				// 認証クラスの初期化
				$license_checker = LicenseChecker::getInstance();
				$license_checker->setApiUrl( $license_check_url );
				$license_checker->setSiteCode( $site_code );

				// 各ライセンスキーの入力値を取得し、認証クラスへセットする
				foreach ( self::$license_key_fields as $slot => $license_key_field ) {
					// 選択中のサイトの区分に、このスロットが該当するか
					$is_applicable = in_array( $selected_license_type, $license_key_field[ 'license_types' ], true );

					// 該当するスロットだけ $_POST から読む。
					// 該当しない（＝画面に出ていない）入力欄に POST で値を足されても、認証対象にしない
					if ( $is_applicable && isset( $_POST[ $license_key_field[ 'field' ] ] ) ) {
						$license_keys[ $slot ] = sanitize_text_field( wp_unslash( $_POST[ $license_key_field[ 'field' ] ] ) );
					}

					// B の対応: send_always なスロット（既存の passport / site）は常に送り、
					// それ以外（booking_manager_pro 等）は選択中の区分に該当するときだけ送る
					if ( $license_key_field[ 'send_always' ] || $is_applicable ) {
						$license_checker->setLicenseKey( $license_key_field[ 'api_param' ], $license_keys[ $slot ] );
					}
				}

				// 認証処理
				$result = $license_checker->getData();

				// 認証結果が返ってきた場合
				if ( $result ) {
					// 認証結果が失敗した場合、ライセンスキーはすべてクリアする
					if ( 'fail' == $result[ 'status' ] ) {
						foreach ( self::$license_key_fields as $slot => $license_key_field ) {
							$license_keys[ $slot ] = '';
						}

					// サイトライセンスキーだけ認証成功の場合、製品ライセンスキーをクリアする
					// （選択中のサイトの区分に該当するスロットのみ対象。該当しないスロットはそもそも空文字のまま）
					} else if ( 'success_site' == $result[ 'status' ] ) {
						foreach ( self::$license_key_fields as $slot => $license_key_field ) {
							if ( 'product' === $license_key_field[ 'kind' ]
								&& in_array( $selected_license_type, $license_key_field[ 'license_types' ], true ) ) {
								$license_keys[ $slot ] = '';
							}
						}

					// 製品ライセンスキー（Vektor Passport または VK Booking Manager Pro 等）だけ
					// 認証成功の場合、サイトライセンスキーをクリアする
					// （選択中のサイトの区分に該当するスロットのみ対象）
					} else if ( in_array( $result[ 'status' ], array( 'success_passport', 'success_product' ), true ) ) {
						foreach ( self::$license_key_fields as $slot => $license_key_field ) {
							if ( 'site' === $license_key_field[ 'kind' ]
								&& in_array( $selected_license_type, $license_key_field[ 'license_types' ], true ) ) {
								$license_keys[ $slot ] = '';
							}
						}

						// R4 の対応: status（success_passport / success_product）は製品同士を区別しない。
						// 選択中の区分に該当する kind = 'product' のスロットを数え、
						// 2つ以上あればどちらが認証を通ったのか判断できないため、
						// 未認証のキーを残すより安全側に倒して該当する製品キーもまとめてクリアする。
						// 該当が1つだけなら、上の分岐と合わせて従来どおり
						// 「製品キーは残し、サイト系だけクリア」の挙動になる
						$applicable_product_slots = array();
						foreach ( self::$license_key_fields as $slot => $license_key_field ) {
							if ( 'product' === $license_key_field[ 'kind' ]
								&& in_array( $selected_license_type, $license_key_field[ 'license_types' ], true ) ) {
								$applicable_product_slots[] = $slot;
							}
						}
						if ( count( $applicable_product_slots ) >= 2 ) {
							foreach ( $applicable_product_slots as $slot ) {
								$license_keys[ $slot ] = '';
							}
						}
					}

					// データダウンロード URL
					// 認証不可なら空文字が入ってくる
					$data_url = $result[ 'data_url' ];

				// 認証結果が返ってこない場合
				} else {
					// 入力値はすべてクリアする
					foreach ( self::$license_key_fields as $slot => $license_key_field ) {
						$license_keys[ $slot ] = '';
					}
					$data_url = '';
				}
			}
		}

		// ライセンスキーが認証エラーで空文字にされた場合
		// メッセージ通知用にエラーフラグを立てる（選択中のサイトの区分に該当するスロットのみ対象）
		foreach ( self::$license_key_fields as $slot => $license_key_field ) {
			if ( ! in_array( $selected_license_type, $license_key_field[ 'license_types' ], true ) ) {
				continue;
			}
			if ( isset( $_POST[ $license_key_field[ 'field' ] ] ) && ! empty( $_POST[ $license_key_field[ 'field' ] ] ) ) {
				if ( '' == $license_keys[ $slot ] ) {
					$error_flags[ $slot ] = true;
				}
			}
		}

		// 管理画面のインポートページを表示
		require_once __DIR__ . '/views/site-list.php';
	}

	/**
	 * Get the SVG image tag.
	 */
	private static function getSvgImageTag( $file, $title ) {
		$image = file_get_contents( $file );
		$encodedImage = base64_encode( $image );
		return '<img src="data:' . 'image/svg+xml' . ';base64,' . $encodedImage . '" alt="' . esc_attr( $title ) . '">';
	}
}