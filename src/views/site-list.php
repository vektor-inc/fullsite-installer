<?php

////////// 事前処理 //////////

// 検索フォームの nonce 検証結果をグローバルに保持する。
// フラグ変数（vkfsi_is_search）ではなく nonce の有効性で判断することで、
// フラグなし・nonce なしで POST されても検索処理をスキップできる。
global $vkfsi_search_nonce_verified;
$vkfsi_search_nonce_verified = isset( $_POST['vkfsi_search_nonce'] ) && wp_verify_nonce( // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- wp_verify_nonce が内部で処理する。
	sanitize_text_field( wp_unslash( $_POST['vkfsi_search_nonce'] ) ),
	'vkfsi_search_action'
);

// 検索用 POST 配列のサニタイズ
global $s_theme;
global $s_license_type;
global $s_author;
global $s_theme_type;
global $s_industry;

$s_theme = isset( $_POST[ 's-theme' ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST[ 's-theme' ] ) ) : [];
$s_license_type = isset( $_POST[ 's-license-type' ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST[ 's-license-type' ] ) ) : [];
$s_author = isset( $_POST[ 's-author' ] ) ? array_map( 'sanitize_text_field', wp_unslash( (array) $_POST[ 's-author' ] ) ) : [];

// 検索値：テーマタイプ
if ( isset( $_POST[ 's-theme-type' ] ) ) {
	$s_theme_type = sanitize_text_field( wp_unslash( $_POST[ 's-theme-type' ] ) );
}

// 検索値：業種
if ( isset( $_POST[ 's-industry' ] ) ) {
	$s_industry = sanitize_text_field( wp_unslash( $_POST[ 's-industry' ] ) );
}

////////// 関数定義 //////////

// ソートキー
$sort_key_array = [
	'post_date.desc' => '公開日 降順',
	'post_date.asc' => '公開日 昇順',
	'post_modified.desc' => '更新日 降順',
	'post_modified.asc' => '更新日 昇順',
	'site_name.desc' => 'タイトル 降順',
	'site_name.asc' => 'タイトル 昇順',
];

/**
 * サイトの業種を配列で取得する
 * サイト一覧 API の industries（全業種名の配列）が空でなければそれを使い、
 * 無い・空のときは industry（1件の文字列）を使う。
 * 空文字・文字列以外の要素は除き、重複を除いた配列を返す。
 * @param array $site サイト情報
 * @return string[] 業種名の配列（業種が無い場合は空配列）
 */
function vkfsi_get_site_industries( $site ) {
	// industries が空でない配列ならそれを、無い・空なら industry（文字列）を要素1つの配列にする。
	if ( ! empty( $site[ 'industries' ] ) && is_array( $site[ 'industries' ] ) ) {
		$industries = $site[ 'industries' ];
	} elseif ( isset( $site[ 'industry' ] ) ) {
		$industries = array( $site[ 'industry' ] );
	} else {
		return array();
	}

	// 文字列以外と空文字を除き、重複を削除して添字を振り直す。
	$result = array();
	foreach ( $industries as $industry ) {
		if ( is_string( $industry ) && '' !== $industry ) {
			$result[] = $industry;
		}
	}
	return array_values( array_unique( $result ) );
}

/**
 * サイト一覧の表示フィルタリング（検索条件の適用）
 * @param array $site サイト情報
 * @return bool true: 検索条件にマッチする、false: 検索条件にマッチしない
 */
function vkfsi_search_filter( $site ) {
	global $vkfsi_search_nonce_verified;
	// nonce が未検証（未送信・改ざん含む）の場合は検索フィルターを適用しない。
	if ( ! $vkfsi_search_nonce_verified ) {
		return true;
	}

	if ( ! isset( $_POST[ 's-search' ] ) ) {
		return true;
	}

	// テーマ
	if ( isset( $_POST[ 's-theme' ] ) ) {
		global $s_theme;
		if ( ! in_array( $site[ 'theme' ], $s_theme ) ) {
			return false;
		}
	}

	// テーマタイプ
	if ( isset( $_POST[ 's-theme-type' ] ) && ! empty( $_POST[ 's-theme-type' ] ) ) {
		global $s_theme_type;
		if ( $site[ 'theme_type' ] !== $s_theme_type ) {
			return false;
		}
	}

	// ライセンス区分
	if ( isset( $_POST[ 's-license-type' ] ) ) {
		global $s_license_type;
		if ( ! in_array( $site[ 'license_type' ], $s_license_type ) ) {
			return false;
		}
	}

	// Author
	if ( isset( $_POST[ 's-author' ] ) ) {
		global $s_author;
		if ( ! in_array( $site[ 'author' ], $s_author ) ) {
			return false;
		}
	}

	// 業種
	if ( isset( $_POST[ 's-industry' ] ) && ! empty( $_POST[ 's-industry' ] ) ) {
		global $s_industry;
		if ( '__unset__' === $s_industry ) {
			// 「業種未設定」選択時は業種が1件も無いサイトのみ通す。
			if ( ! empty( vkfsi_get_site_industries( $site ) ) ) {
				return false;
			}
		} elseif ( ! in_array( $s_industry, vkfsi_get_site_industries( $site ), true ) ) {
			// 選んだ業種をいずれにも持たないサイトは除く。
			return false;
		}
	}

	// キーワード
	if ( isset( $_POST[ 's-keyword' ] ) ) {
		$input_keyword = sanitize_text_field( wp_unslash( $_POST[ 's-keyword' ] ) );
		$input_keyword = str_replace( '　', ' ', $input_keyword );
		$keyword_array = explode( ' ', $input_keyword );
		$match_counter = 0;
		foreach ( $keyword_array as $keyword ) {
			if ( strpos( $site[ 'site_name' ], $keyword ) !== false
				|| strpos( $site[ 'description' ], $keyword ) !== false ) {
				$match_counter++;
			}
		}
		if ( $match_counter !== count( $keyword_array ) ) {
			return false;
		}
	}

	return true;
}

/**
 * 販売価格情報
 *
 * @param array $site
 *
 * @return array $price_data
 */
function vkfst_get_display_price_data( $site ) {
	$price_normal = isset( $site[ 'shop-item' ][ 'price' ] ) ? $site[ 'shop-item' ][ 'price' ] : '';
	$price_discount = isset( $site[ 'shop-item' ][ 'price_discount' ] ) ? $site[ 'shop-item' ][ 'price_discount' ] : '';

	$price_data = array(
		'display_mode'   => '',
		'price_deleted'  => '',
		'price_discount' => '',
		'price_normal'   => '',
	);

	// 無料（ 0円入力のある場合は特別に0円になっている ）
	if ( empty( $price_normal ) && empty( $price_discount ) && '0' !== $price_discount ) {
		$price_data[ 'display_mode' ] = 'free';
	} elseif ( ! empty( $price_discount ) ) {
		$price_data[ 'display_mode' ]   = 'discount';
		$price_data[ 'price_deleted' ]  = number_format( vkfst_string_to_number( $price_normal ) );
		$price_data[ 'price_discount' ] = number_format( vkfst_string_to_number( $price_discount ) );
	} elseif ( '0' === $price_discount ) {
		$price_data[ 'display_mode' ]   = 'discount_free';
		// 割引で 0 円にしているが通常価格が未記入の場合
		if ( $price_normal ) {
			$price_data[ 'price_deleted' ]  = number_format( vkfst_string_to_number( $price_normal ) );
		}
		$price_data[ 'price_discount' ]  = number_format( vkfst_string_to_number( $price_discount ) );
	} elseif ( empty( $price_discount ) && ! empty( $price_normal ) ) {
		$price_data[ 'display_mode' ]   = 'normal';
		$price_data[ 'price_normal' ]  = number_format( vkfst_string_to_number( $price_normal ) );
	} else {
		$price_data[ 'display_mode' ] = 'normal';
		$price_data[ 'price_normal' ] = number_format( vkfst_string_to_number( $price_normal ) );
	}

	return $price_data;
}

function vkfst_get_display_price_html( $price_data ) {
	$price_html = '';

	// 打ち消し価格
	if ( ! empty( $price_data[ 'price_deleted' ] ) ){
		$price_html .= '<span class="vkfsi_price_del">¥' . number_format( vkfst_string_to_number( $price_data[ 'price_deleted' ] ) ) . '円<span class="vkfsi_price_tax">(税込)</span></span>';
	}

	// 割引価格
	if ( isset( $price_data[ 'price_discount' ] ) && '' !== $price_data[ 'price_discount' ] ){
		$price_html .= '<span class="vkfsi_price vkfsi_price_discount">¥<span class="vkfsi_price_number">' . number_format( vkfst_string_to_number( $price_data[ 'price_discount' ] ) ) . '</span>円<span class="vkfsi_price_tax">(税込)</span></span>';
	}

	// 通常価格
	if ( isset( $price_data[ 'price_normal' ] ) && '' !== $price_data[ 'price_normal' ] ){
		$price_html .= '<span class="vkfsi_price vkfsi_price_no_discount">¥<span class="vkfsi_price_number">' . number_format( vkfst_string_to_number(  $price_data[ 'price_normal' ] ) ) . '</span>円<span class="vkfsi_price_tax">(税込)</span></span>';
	}

	// 無料
	if ( isset( $price_data[ 'display_mode' ] ) && 'free' === $price_data[ 'display_mode' ] ){
		$price_html .= '<span class="vkfsi_price vkfsi_price_no_discount">無料</span>';
	}

	return $price_html;
}

function vkfst_string_to_number( $number_string ){
	$number = (int) str_replace( ',', '', $number_string );
	return $number;
}

////////// 表示処理 //////////

// スタイルシートの読み込み
echo '<style>';
$css = file_get_contents( __DIR__ . '/../assets/css/style.css' );
if ( $css !== false ) {
	echo $css;
}
echo '</style>';

// サイト一覧画面ヘッダー
echo '<div class="wrap vkfsi_admin-page">';
echo '<h1 class="vkfsi_logo">';
echo $titleImage;
echo '</h1>';

// 設定追加用のアクションフック
do_action( 'vkfsi_add_settings' );

// 検索フォーム用に各値を取得
$search_theme_array = []; // テーマ名の配列
$search_theme_type_array = []; // テーマタイプの配列
$search_license_type_array = []; // ライセンス区分の配列
$search_author_array = []; // Author の配列
$search_industry_array = []; // 業種の配列
$has_unset_industry = false; // 業種未設定のサイトが存在するか
foreach ( $sites as $site ) {
	$search_theme_array[] = $site[ 'theme' ];
	$search_theme_type_array[] = $site[ 'theme_type' ];
	$search_license_type_array[] = $site[ 'license_type' ];
	$search_author_array[] = $site[ 'author' ];
	// 業種を1件ずつ展開して選択肢に加える。業種が1件も無いサイトは未設定として扱う。
	$site_industries = vkfsi_get_site_industries( $site );
	if ( empty( $site_industries ) ) {
		$has_unset_industry = true;
	}
	foreach ( $site_industries as $site_industry ) {
		$search_industry_array[] = $site_industry;
	}
}

// 重複削除後に昇順ソートして選択肢の並びを決定的にする。
$search_theme_array = array_unique( $search_theme_array );
sort( $search_theme_array );
$search_theme_type_array = array_unique( $search_theme_type_array );
sort( $search_theme_type_array );
$search_license_type_array = array_unique( $search_license_type_array );
sort( $search_license_type_array );
$search_author_array = array_unique( $search_author_array );
sort( $search_author_array );
$search_industry_array = array_unique( $search_industry_array );
sort( $search_industry_array );

// 検索フォーム
echo '<div class="vkfsi_search-form">';
echo '<form method="post" action="">';
wp_nonce_field( 'vkfsi_search_action', 'vkfsi_search_nonce' );
echo '<input type="hidden" name="s-search" value="on">';

echo '<h3>サイト検索</h3>';
echo '<div class="vkfsi_search-content">';

// 検索フォーム - テーマ
echo '<div class="vkfsi_search-item">';
echo '<fieldset>';
echo '<legend>テーマ</legend>';
echo '<ul class="vkfsi_input-wrap">';
foreach ( $search_theme_array as $theme ) {
	$checked = '';
	if ( in_array( $theme, $s_theme ) ) {
		$checked = 'checked';
	}
	echo '<li><label>';
	echo '<input type="checkbox" name="s-theme[]" value="' . esc_attr( $theme ) . '" ' . $checked . '>';
	echo esc_html( $theme );
	echo '</label></li>';
}
echo '</ul>';
echo '</fieldset>';
echo '</div>';

// 検索フォーム - テーマタイプ
echo '<div class="vkfsi_search-item">';
echo '<label for="s-theme-type">テーマタイプ</label>';
echo '<div class="vkfsi_input-wrap">';
echo '<select name="s-theme-type" id="s-theme-type">';
echo '<option value="">指定なし</option>';
foreach ( $search_theme_type_array as $theme_type ) {
	if ( empty( $theme_type ) ) {
		continue;
	}
	$selected = '';
	if ( isset( $s_theme_type ) && $theme_type === $s_theme_type ) {
		$selected = 'selected';
	}
	echo '<option value="' . esc_attr( $theme_type ) . '" ' . $selected . '>';
	echo esc_html( $theme_type );
	echo '</option>';
}
echo '</select>';
echo '</div>';
echo '</div>';

// 検索フォーム - 業種（業種が 1 件以上ある場合のみ表示。未設定選択肢は $has_unset_industry で制御）
if ( count( $search_industry_array ) > 0 ) {
	echo '<div class="vkfsi_search-item">';
	echo '<label for="s-industry">業種</label>';
	echo '<div class="vkfsi_input-wrap">';
	echo '<select name="s-industry" id="s-industry">';
	echo '<option value="">指定なし</option>';
	// 業種未設定サイトが 1 件以上ある場合のみ選択肢を追加する（「指定なし」の直後に配置）。
	if ( $has_unset_industry ) {
		$selected = ( isset( $s_industry ) && '__unset__' === $s_industry ) ? 'selected' : '';
		echo '<option value="__unset__" ' . $selected . '>未設定</option>';
	}
	foreach ( $search_industry_array as $industry ) {
		$selected = '';
		if ( isset( $s_industry ) && $industry === $s_industry ) {
			$selected = 'selected';
		}
		echo '<option value="' . esc_attr( $industry ) . '" ' . $selected . '>';
		echo esc_html( $industry );
		echo '</option>';
	}
	echo '</select>';
	echo '</div>';
	echo '</div>';
}

// 検索フォーム - ライセンス区分
echo '<div class="vkfsi_search-item">';
echo '<fieldset>';
echo '<legend>ライセンス区分</legend>';
echo '<ul class="vkfsi_input-wrap">';
foreach ( self::$license_type_name_array as $license_type => $license_name ) {
	$checked = '';
	if ( in_array( $license_type, $s_license_type ) ) {
		$checked = 'checked';
	}
	echo '<li><label>';
	echo '<input type="checkbox" name="s-license-type[]" value="' . esc_attr( $license_type ) . '" ' . $checked . '>';
	echo esc_html( $license_name );
	echo '</label></li>';
}
echo '</ul>';
echo '</fieldset>';
echo '</div>';

// 検索フォーム - Author
// Author 検索は一旦非表示（issue #14）。再表示する場合は下記 $show_author_search を true にする。
$show_author_search = false;
if ( $show_author_search ) {
	echo '<div class="vkfsi_search-item">';
	echo '<fieldset>';
	echo '<legend>Author</legend>';
	echo '<ul class="vkfsi_input-wrap">';
	foreach ( $search_author_array as $author ) {
		$checked = '';
		if ( in_array( $author, $s_author ) ) {
			$checked = 'checked';
		}
		echo '<li><label>';
		echo '<input type="checkbox" name="s-author[]" value="' . esc_attr( $author ) . '" ' . $checked . '>';
		echo esc_html( $author );
		echo '</label></li>';
	}
	echo '</ul>';
	echo '</fieldset>';
	echo '</div>';
}

// 検索フォーム - キーワード
echo '<div class="vkfsi_search-item">';
$keyword = '';
if ( isset( $_POST[ 's-keyword' ] ) ) {
	$keyword = sanitize_text_field( wp_unslash( $_POST[ 's-keyword' ] ) );
}
echo '<label for="s-keyword">キーワード</label>';
echo '<div class="vkfsi_input-wrap">';
echo '<input type="text" name="s-keyword" id="s-keyword" value="' . esc_attr( $keyword ) . '">';
echo '</div>';
echo '</div>';

// 検索フォーム - 表示順
echo '<div class="vkfsi_search-item">';
echo '<label for="s-sort">表示順</label>';
echo '<div class="vkfsi_input-wrap">';
echo '<select name="s-sort" id="s-sort">';
echo '<option value="">指定なし</option>';

$sort_value = isset( $_POST[ 's-sort' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 's-sort' ] ) ) : '';
foreach ( $sort_key_array as $sort_key => $sort_name ) {
	$selected = '';
	if ( $sort_key === $sort_value ) {
		$selected = 'selected';
	}
	echo '<option value="' . esc_attr( $sort_key ) . '" ' . $selected . '>';
	echo esc_html( $sort_name );
	echo '</option>';
}
echo '</select>';
echo '</div>';
echo '</div>';

echo '</div>'; // vkfsi_search-content

// 検索フォーム - 検索ボタン / リセットボタン
echo '<input type="submit" value="検索" class="button button-primary">';

// POST なしで同ページへ遷移することで全条件をクリアする。
$reset_url = menu_page_url( sanitize_text_field( wp_unslash( $_GET['page'] ?? '' ) ), false ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- ページスラッグの取得のみで書き込みは行わない。
echo ' <a href="' . esc_url( $reset_url ) . '" class="button">検索条件をリセット</a>';

echo '</form>';
echo '</div>'; // vkfsi_search-form

// 指定された site_code があれば、そのサイトまでスクロールさせる
$vkfsi_code = isset( $_POST[ 'vkfsi_code' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'vkfsi_code' ] ) ) : '';
?>
<script>
	jQuery( function( $ ) {
		var site_code = '<?php echo esc_js( $vkfsi_code ); ?>';
		if ( site_code != '' ) {
			var target = $( '#div-' + site_code );
			if ( target.length ) {
				var position = target.offset().top;
				$( 'html, body' ).animate( { scrollTop: position }, 500 );
			}
		}
	});
</script>
<?php

// 検索条件にマッチしたもののみを抽出
$filtered_sites = [];
foreach ( $sites as $site ) {
	// 検索条件にマッチしなければスキップ
	if ( ! vkfsi_search_filter( $site ) ) {
		continue;
	}
	$filtered_sites[] = $site;
}

if ( count( $filtered_sites ) === 0 ) {
	// 有効な絞り込み条件を収集する（サニタイズ済みグローバルを再利用）。
	$active_conditions = [];
	if ( ! empty( $s_theme ) ) {
		$active_conditions[] = 'テーマ: ' . implode( ', ', $s_theme );
	}
	if ( isset( $s_theme_type ) && '' !== $s_theme_type ) {
		$active_conditions[] = 'テーマタイプ: ' . $s_theme_type;
	}
	if ( isset( $s_industry ) && '' !== $s_industry ) {
		$active_conditions[] = '業種: ' . ( '__unset__' === $s_industry ? '未設定' : $s_industry );
	}
	if ( ! empty( $s_license_type ) ) {
		$active_conditions[] = 'ライセンス区分: ' . implode( ', ', $s_license_type );
	}
	if ( ! empty( $s_author ) ) {
		$active_conditions[] = 'Author: ' . implode( ', ', $s_author );
	}
	if ( isset( $keyword ) && '' !== $keyword ) {
		$active_conditions[] = 'キーワード: ' . $keyword;
	}
	echo '<div class="notice notice-info">';
	echo '<p><strong>該当するサイトが見つかりませんでした。</strong></p>';
	if ( ! empty( $active_conditions ) ) {
		echo '<p>絞り込み条件: ' . implode( ' ／ ', array_map( 'esc_html', $active_conditions ) ) . '</p>';
	}
	echo '<p><a href="' . esc_url( $reset_url ) . '" class="button button-secondary">検索条件をリセット</a></p>';
	echo '</div>';
} else {
	echo '<p>インストールするサイトを選択してください</p>';

	// 表示順ソート
	$sort_value = isset( $_POST[ 's-sort' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 's-sort' ] ) ) : '';
	if ( $sort_value && isset( $sort_key_array[ $sort_value ] ) ) {
		$sort_parts = explode( '.', $sort_value, 2 );
		$sort_field = $sort_parts[0];
		$sort_dir = $sort_parts[1] ?? 'asc';
		usort( $filtered_sites, function( $a, $b ) use ( $sort_field, $sort_dir ) {
			$val_a = $a[ $sort_field ] ?? '';
			$val_b = $b[ $sort_field ] ?? '';
			// 日付フィールドは Unix タイムスタンプに変換して数値比較
			if ( in_array( $sort_field, [ 'post_date', 'post_modified' ] ) ) {
				$time_a = $val_a ? strtotime( $val_a ) : 0;
				$time_b = $val_b ? strtotime( $val_b ) : 0;
				$cmp = $time_a <=> $time_b;
			} else {
				$cmp = strcmp( $val_a, $val_b );
			}
			return $sort_dir === 'desc' ? -$cmp : $cmp;
		} );
	}
}

// 検索条件用 hidden タグ
$search_hidden = wp_nonce_field( 'vkfsi_search_action', 'vkfsi_search_nonce', false, false );
foreach ( $_POST as $key => $value ) {
	if ( 0 === strpos( $key, 's-' ) ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $v ) {
				$v = sanitize_text_field( wp_unslash( $v ) );
				$search_hidden .= '<input type="hidden" name="' . esc_attr( $key ) . '[]" value="' . esc_attr( $v ) . '">';
			}
		} else {
			$value = sanitize_text_field( wp_unslash( $value ) );
			$search_hidden .= '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '">';
		}
	}
}

// サイト一覧の表示
echo '<div class="vkfsi_sites">';
foreach ( $filtered_sites as $site ) {
	// サイトデータの表示
	echo '<div id="div-' . esc_attr( $site[ 'site_code' ] ) . '" class="vkfsi_site">';

	// フォーム
	echo '<form method="post" action="">';
	wp_nonce_field( 'vkfsi_license_action', 'vkfsi_license_nonce' );

	// サイトコードとライセンスタイプ
	echo '<input type="hidden" name="vkfsi_code" value="' . esc_html( $site[ 'site_code' ] ) . '">';
	echo '<input type="hidden" name="vkfsi_license_type" value="' . esc_html( $site[ 'license_type' ] ) . '">';

	// 検索条件用 hidden タグ
	echo $search_hidden;

	// サムネイル画像
	echo '<a href="' . esc_url( $site[ 'demo_url' ] ) . '" target="_blank">';
	echo '<img src="' . esc_url( $site[ 'thumbnail_url' ] ) . '" alt="' . esc_attr( $site[ 'site_name' ] ) . '" width="300" class="vkfsi_thumbnail">';
	echo '</a>';

	// 動作環境（必要な WordPress・PHP と、今の環境で使えない理由）
	$requirement_status     = self::getSiteRequirementStatus( $site );
	$has_requirement_errors = ! empty( $requirement_status['errors'] );
	$requirement_notice_id  = 'vkfsi_requirement-notice-' . $site['site_code'];

	// サイト名の表示
	echo '<h3>' . esc_html( $site[ 'site_name' ] ) . '</h3>';

	// 表示名は self::$license_type_name_array（Installer.php）の対応表を参照する
	// 表示名の追加はそちらの配列に足すだけでよく、ここでは二重管理しない
	$license_type = isset( self::$license_type_name_array[ $site[ 'license_type' ] ] )
		? self::$license_type_name_array[ $site[ 'license_type' ] ]
		: '';

	echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">ライセンスタイプ</span></dt><dd>' . esc_html( $license_type ) . '</dd></dl>';
	// 使用テーマの表示
	echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">使用テーマ</span></dt><dd>' . esc_html( $site[ 'theme' ] ). '</dd></dl>';

	echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">テーマタイプ</span></dt><dd>' . esc_html( $site[ 'theme_type' ] ). '</dd></dl>';

	// 業種は業種セレクトと同じ並び順で「, 」区切りにする（業種名に「・」を含むため「・」は使わない）。
	$site_industries = vkfsi_get_site_industries( $site );
	sort( $site_industries );
	$site_industry_text = empty( $site_industries ) ? '未設定' : implode( ', ', $site_industries );
	echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">業種</span></dt><dd>' . esc_html( $site_industry_text ) . '</dd></dl>';

	// Author の表示
	echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">Author</span></dt><dd>' . esc_html( $site[ 'author' ] ) . '</dd></dl>';

	// 動作環境の表示（値がある項目だけ。両方無ければ行ごと出さない）
	if ( '' !== $requirement_status['requires_wp'] || '' !== $requirement_status['requires_php'] ) {
		echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">' . esc_html__( '動作環境', 'fullsite-installer' ) . '</span></dt><dd>';
		if ( '' !== $requirement_status['requires_wp'] ) {
			echo '<span class="vkfsi_requirement-item">' . esc_html(
				sprintf(
					/* translators: %s: required WordPress version */
					__( 'WordPress %s 以上', 'fullsite-installer' ),
					$requirement_status['requires_wp']
				)
			) . '</span>';
		}
		if ( '' !== $requirement_status['requires_php'] ) {
			echo '<span class="vkfsi_requirement-item">' . esc_html(
				sprintf(
					/* translators: %s: required PHP version */
					__( 'PHP %s 以上', 'fullsite-installer' ),
					$requirement_status['requires_php']
				)
			) . '</span>';
		}
		echo '</dd></dl>';
	}

	// Price
	$price_data = vkfst_get_display_price_data( $site );
	$price_html = '<div class="vkfsi_price-outer">';
	$price_html .= vkfst_get_display_price_html( $price_data );

	// 「別途製品が必要です」の注記を、この license_type に該当する定義配列の price_note からすべて出す
	foreach ( self::$license_key_fields as $slot => $license_key_field ) {
		if ( empty( $license_key_field[ 'price_note' ] ) ) {
			continue;
		}
		if ( in_array( $site[ 'license_type' ], $license_key_field[ 'license_types' ], true ) ) {
			// price_note は定義配列側の固定文字列だが、$license_key_fields は他の
			// プラグイン・テーマからも書き換えられうる static プロパティのため、
			// 出力時にも wp_kses_post() を通して任意 HTML の出口にならないようにする
			$price_html .= wp_kses_post( $license_key_field[ 'price_note' ] );
		}
	}
	$price_html .= '</div>'; // vkfsi_price-outer

	echo '<dl class="vkfsi_table"><dt><span class="vkfsi_table_label">販売価格</span></dt><dd>';
	echo $price_html;
	echo '</dd></dl>';

	echo '<div class="vkfsi_description">';
	echo esc_html( $site[ 'description' ] );
	echo '</div>';

	// $data_url はループの外からもってきているので、ループ内で $site の内容に応じて書き換えてしまうとるとインストール URL がおかしくなるので注意
	if ( VK_FULLSITE_INSTALLER_LICENSE_TYPE_FREE === $site[ 'license_type' ] ) {
		$submit_data_url = $site[ 'data_url' ];
	} else {
		$submit_data_url = $data_url;
	}
	echo '<input type="hidden" name="vkfsi_data_url" value="' . esc_url( $submit_data_url ) . '">';

	echo '<div class="vkfsi_btn-outer">';
	echo '<div class="vkfsi_btn-inner">';

	// デモサイトへのリンク表示
	echo '<p class="vkfsi_site-demo-url">
		<a href="' . esc_url( $site[ 'demo_url' ] ) . '" target="_blank" class="button vkfsi_button-with-icon">
			<span class="vkfsi_button-text">デモサイトを見る</span>
			<svg class="vkfsi_icon" width="18" height="18" aria-hidden="true">
				<use xlink:href="#icon-external-link"></use>
			</svg>
		</a>
	</p>';

	// 動作環境の通知（使えない理由はエラー、更新推奨は警告）
	if ( $has_requirement_errors ) {
		echo '<div class="notice notice-error inline vkfsi_requirement-notice" id="' . esc_attr( $requirement_notice_id ) . '">';
		foreach ( $requirement_status['errors'] as $requirement_error ) {
			echo '<p>' . esc_html( $requirement_error['message'] );
			// update_core が無い利用者（DISALLOW_FILE_MODS・マルチサイトの子サイト管理者など）には権限エラーになるため、リンクを出さない
			if ( 'wp' === $requirement_error['type'] && current_user_can( 'update_core' ) ) {
				echo ' <a href="' . esc_url( admin_url( 'update-core.php' ) ) . '">' . esc_html__( 'WordPress を更新する', 'fullsite-installer' ) . '</a>';
			}
			echo '</p>';
		}
		echo '</div>';
	} elseif ( '' !== $requirement_status['warning'] ) {
		echo '<div class="notice notice-warning inline vkfsi_requirement-notice"><p>' . esc_html( $requirement_status['warning'] ) . '</p></div>';
	}

	// インポートボタンの表示処理
	// 要件を満たさない場合は、無料・有料を問わず押せないボタンにする（id の重複を避けるため id は付けない）
	if ( $has_requirement_errors ) {
		echo '<p class="submit">
			<button type="submit" name="select_site" class="button button-primary vkfsi_button-with-icon" disabled aria-describedby="' . esc_attr( $requirement_notice_id ) . '">
				<span class="vkfsi_button-text">このサイトをインポート</span>
				<svg class="vkfsi_icon" width="18" height="18" aria-hidden="true">
					<use xlink:href="#icon-import"></use>
				</svg>
			</button>
		</p>';

	// 無料版の場合は無条件で表示する
	} elseif ( VK_FULLSITE_INSTALLER_LICENSE_TYPE_FREE === $site[ 'license_type' ] ) {
		echo '<p class="submit">
			<button type="submit" name="select_site" id="select_site" class="button button-primary vkfsi_button-with-icon">
				<span class="vkfsi_button-text">このサイトをインポート</span>
				<svg class="vkfsi_icon" width="18" height="18" aria-hidden="true">
					<use xlink:href="#icon-import"></use>
				</svg>
			</button>
		</p>';

	// 有料版の場合は、ダウンロード URL が空文字でなければ、インポートボタンを表示
	} else {
		if ( '' !== $data_url && $site_code === $site[ 'site_code' ] ) {
			echo '<p class="submit">
				<button type="submit" name="select_site" id="select_site" class="button button-primary vkfsi_button-with-icon">
					<span class="vkfsi_button-text">このサイトをインポート</span>
					<svg class="vkfsi_icon" width="18" height="18" aria-hidden="true">
						<use xlink:href="#icon-import"></use>
					</svg>
				</button>
			</p>';
		}
	}

	// 各ライセンスキーの入力欄
	// self::$license_key_fields に定義した区分ぶんだけループする。製品が増えても定義配列に足すだけでよい
	// 要件を満たさないサイトは、使えないデータのキーを買わせないため入力欄・保存・購入ボタンを出さない
	$visible_license_key_fields = $has_requirement_errors ? array() : self::$license_key_fields;
	foreach ( $visible_license_key_fields as $slot => $license_key_field ) {
		// このサイトの license_type に該当しない入力欄は出さない
		if ( ! in_array( $site[ 'license_type' ], $license_key_field[ 'license_types' ], true ) ) {
			continue;
		}

		// 保存ボタンを押したサイトコードと同じ場合のみ、入力値・エラーを表示する
		$is_current_site = ( $site_code === $site[ 'site_code' ] );
		$input_value      = $is_current_site ? $license_keys[ $slot ] : '';
		$has_error        = $is_current_site && ! empty( $error_flags[ $slot ] );

		// この画面はデモサイトごとにカードが繰り返されるため、id / for はサイトコードを含めて一意にする
		$field_id = $license_key_field[ 'field' ] . '-' . $site[ 'site_code' ];
		$error_id = $field_id . '-error';

		echo '<label for="' . esc_attr( $field_id ) . '">' . esc_html( $license_key_field[ 'label' ] ) . '</label>';
		echo '<div class="vkfsi_license-form">';

		// エラーメッセージを表示
		if ( $has_error ) {
			echo '<div class="vkfsi_error" id="' . esc_attr( $error_id ) . '">' . esc_html( $license_key_field[ 'error_message' ] ) . '</div>';
		}

		// エラーが出ているときだけ aria-describedby で入力欄とエラーメッセージを関連付ける
		$aria_describedby = $has_error ? ' aria-describedby="' . esc_attr( $error_id ) . '"' : '';
		echo '<input type="password" id="' . esc_attr( $field_id ) . '" name="' . esc_attr( $license_key_field[ 'field' ] ) . '" value="' . esc_attr( $input_value ) . '"' . $aria_describedby . '>';
		submit_button( '保存', 'primary', $license_key_field[ 'save_button' ] );

		// 購入ボタン。purchase_url が無ければデモサイトごとの購入リンクを使う
		$buy_url = ! empty( $license_key_field[ 'purchase_url' ] ) ? $license_key_field[ 'purchase_url' ] : ( $site[ 'shop-item' ][ 'buy-link' ] ?? '' );
		echo '<a href="' . esc_url( $buy_url ) . '" target="_blank">';
		echo '<button type="button" class="button button-primary">購入</button>';
		echo '</a>';
		echo '</div>';
	}

	echo '</div>';
	echo '</div>';
	echo '</form>';
	echo '</div>';
}
echo '</div>';
echo '</div>';
