<?php
/**
 * Plugin Name:       LRC 歌词与试听
 * Plugin URI:        https://github.com/thriken/lrc-lyrics-player
 * Description:       提供 [lrc] / [wy] / [bili] 短代码：歌词与试听同步显示，并保留 LRC 文件下载。
 * Version:           1.0.27
 * Requires at least: 5.6
 * Requires PHP:      7.4
 * Author:            thriken
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       lrc-lyrics-player
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'LRC_PLAYER_VERSION', '1.0.27' );
define( 'LRC_PLAYER_URL', plugin_dir_url( __FILE__ ) );

/* ---------------------------------------------------------------
 * 资源：古风风格样式 + 下载按钮脚本
 * ------------------------------------------------------------- */
class LRC_Lyrics_Player {
	private static $instance = null;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	public function enqueue_assets() {
		if ( ! is_admin() ) {
			wp_enqueue_style( 'lrc-player-style', LRC_PLAYER_URL . 'assets/lrc-player.css', array(), LRC_PLAYER_VERSION );
			wp_enqueue_script( 'lrc-player-script', LRC_PLAYER_URL . 'assets/lrc-player.js', array(), LRC_PLAYER_VERSION, true );
		}
	}
}
LRC_Lyrics_Player::get_instance();

/* ---------------------------------------------------------------
 * 播放器辅助函数
 * ------------------------------------------------------------- */
function lrc_player_is_audio_url( $url ) {
	return (bool) preg_match( '/\.(mp3|m4a|aac|ogg|wav)(?:[?#].*)?$/i', $url );
}

function lrc_player_netease_url( $id ) {
	return 'https://music.163.com/song/media/outer/url?id=' . absint( $id ) . '.mp3';
}

function lrc_player_parse_bili_id( $value ) {
	$value = trim( (string) $value );
	if ( preg_match( '/(?:www\.)?bilibili\.com\/video\/(BV[0-9A-Za-z]{10})/i', $value, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '/[?&]bvid=(BV[0-9A-Za-z]{10})/i', $value, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '/^BV[0-9A-Za-z]{10}$/i', $value ) ) {
		return $value;
	}
	if ( preg_match( '/(?:^|[?&\/])av(\d+)/i', $value, $m ) ) {
		return 'av' . absint( $m[1] );
	}
	return '';
}

function lrc_player_bili_src( $id, $page = 1, $t = 0, $auto = false ) {
	$query = array(
		'page'         => max( 1, absint( $page ) ),
		'danmaku'      => 0,
		'autoplay'     => $auto ? 1 : 0,
		'high_quality' => 1,
		'refer'        => 0,
	);
	if ( 0 === stripos( $id, 'av' ) ) {
		$query['aid'] = absint( substr( $id, 2 ) );
	} else {
		$query['bvid'] = $id;
	}
	$t = max( 0, (float) $t );
	if ( $t > 0 ) {
		$query['t'] = (int) ceil( $t );
	}
	return 'https://player.bilibili.com/player.html?' . http_build_query( $query, '', '&' );
}

function lrc_player_bili_html( $id, $page = 1, $show = false, $auto = false ) {
	$id = lrc_player_parse_bili_id( $id );
	if ( '' === $id ) {
		return '<p class="gf-lyrics-empty">请填写 B 站 BV 号或视频链接，例如：[bili]BV1xx411c7mD[/bili]</p>';
	}

	$page    = max( 1, absint( $page ) );
	$show    = $show ? 1 : 0;
	$auto    = $auto ? 1 : 0;
	$src     = lrc_player_bili_src( $id, $page, 0, $auto );
	$base    = lrc_player_bili_src( $id, $page, 0, false );
	$note    = $show ? 'B站视频音源（画面已显示）' : 'B站视频音源（画面默认隐藏）';

	$html = '<div class="gf-bili-audio" data-gf-bili data-bili-id="' . esc_attr( $id ) . '" data-page="' . $page
		. '" data-show="' . $show . '" data-auto="' . $auto . '" data-base-src="' . esc_attr( $base ) . '">';
	$html .= '<div class="gf-bili-controls">';
	$html .= '<button type="button" class="gf-bili-play">▶ 播放</button>';
	$html .= '<button type="button" class="gf-bili-reset">从头同步</button>';
	$html .= '<button type="button" class="gf-bili-view">' . ( $show ? '隐藏画面' : '显示画面' ) . '</button>';
	$html .= '<span class="gf-bili-status">' . esc_html( $note ) . '</span>';
	$html .= '</div>';
	$html .= '<div class="gf-bili-frame"' . ( $show ? '' : ' hidden' ) . '>';
	$html .= '<iframe src="' . esc_url( $src ) . '" title="B站视频音源" scrolling="no" frameborder="0"'
		. ' allow="autoplay; encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>';
	$html .= '</div>';
	$html .= '<div class="gf-audio-note">B站外链播放器未公开播放进度接口，歌词按本页同步时钟滚动；点歌词或“从头同步”会重建播放器并发送 seek 指令。若仍从上次位置继续，请点“显示画面”手动拖回开头后再点“从头同步”。</div>';
	$html .= '</div>';
	return $html;
}

function lrc_player_find_bili_id( $content ) {
	$content = (string) $content;
	if ( preg_match( '/\[bili[^\]]*\]\s*([^\s\[\]]+)\s*\[\/bili\]/i', $content, $m ) ) {
		$id = lrc_player_parse_bili_id( $m[1] );
		if ( '' !== $id ) {
			return $id;
		}
	}
	return lrc_player_parse_bili_id( $content );
}

function lrc_player_global_autoplay() {
	$options = function_exists( 'get_option' ) ? get_option( 'gufeng_theme_options', array() ) : array();
	return is_array( $options ) && ! empty( $options['autoplay'] );
}

function lrc_player_audio_html( $src, $note = '', $auto = false ) {
	$src = trim( (string) $src );
	if ( '' === $src ) {
		return '';
	}
	$html = '<div class="gf-audio" data-gf-audio>';
	$html .= '<audio src="' . esc_url( $src ) . '" controls' . ( $auto ? ' autoplay' : '' ) . '>你的浏览器不支持音频播放。</audio>';
	$html .= '<div class="gf-audio-note">';
	$html .= $note ? $note : '若无法播放，可 <a href="' . esc_url( $src ) . '" target="_blank" rel="noopener">在新窗口打开音频</a>。';
	$html .= '</div></div>';
	return $html;
}

function lrc_player_listen_link_html( $url, $label = '前往试听页面' ) {
	return '<div class="gf-audio"><a class="gf-listen-link" href="' . esc_url( $url ) . '" target="_blank" rel="noopener nofollow">'
		. esc_html( $label ) . '</a><div class="gf-audio-note">该链接是试听页面而非直接音频，无法在本页同步歌词。</div></div>';
}

/**
 * 从正文中寻找试听源： [mp3]地址[/mp3] → [wy]ID[/wy] → 裸音频地址。
 */
function lrc_player_find_audio_url( $content ) {
	$content = (string) $content;
	if ( preg_match( '/\[mp3[^\]]*\]\s*(https?:\/\/[^\s\[\]<>]+)\s*\[\/mp3\]/i', $content, $m )
		&& lrc_player_is_audio_url( $m[1] ) ) {
		return trim( $m[1] );
	}
	if ( preg_match( '/\[wy[^\]]*\]\s*(\d{3,})\s*\[\/wy\]/i', $content, $m ) ) {
		return lrc_player_netease_url( $m[1] );
	}
	if ( preg_match( '/https?:\/\/[^\s\[\]<>"\']+\.(?:mp3|m4a|aac|ogg|wav)(?:[?#][^\s\[\]<>"\']*)?/i', $content, $m ) ) {
		return $m[0];
	}
	return '';
}

/* ---------------------------------------------------------------
 * LRC 解析与渲染（含下载按钮）
 * ------------------------------------------------------------- */
function lrc_player_normalize_lrc( $raw ) {
	$raw = html_entity_decode( (string) $raw, ENT_QUOTES, 'UTF-8' );
	$raw = preg_replace( '#<\s*br\s*/?\s*>[ \t]*\n#i', "\n", $raw );
	$raw = preg_replace( '#<\s*br\s*/?\s*>#i', "\n", $raw );
	$raw = strip_tags( (string) $raw );
	return str_replace( array( "\r\n", "\r" ), "\n", $raw );
}

function lrc_player_parse_lrc( $raw ) {
	$raw  = lrc_player_normalize_lrc( $raw );
	$meta = array();
	$offset = 0;
	$lines  = array();

	foreach ( explode( "\n", $raw ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}

		if ( preg_match( '/^\[(ar|ti|al|by|offset|length|re|ve)\s*:\s*(.*?)\]$/i', $line, $tag ) ) {
			$key = strtolower( $tag[1] );
			$value = trim( $tag[2] );
			if ( 'offset' === $key ) {
				$offset = (int) $value;
			} elseif ( in_array( $key, array( 'ar', 'ti', 'al', 'by' ), true ) && '' !== $value ) {
				$meta[ $key ] = $value;
			}
			continue;
		}

		if ( ! preg_match_all( '/\[(\d{1,3}):(\d{1,2}(?:\.\d{1,3})?)\]/', $line, $matches, PREG_SET_ORDER ) ) {
			continue;
		}
		$text = trim( preg_replace( '/\[\d{1,3}:\d{1,2}(?:\.\d{1,3})?\]/', '', $line ) );
		if ( '' === $text ) {
			continue;
		}
		foreach ( $matches as $match ) {
			$time = ( (int) $match[1] * 60 ) + (float) $match[2] + ( $offset / 1000 );
			$lines[] = array(
				'time' => max( 0, $time ),
				'text' => $text,
			);
		}
	}

	usort( $lines, function ( $a, $b ) {
		if ( abs( $a['time'] - $b['time'] ) < 0.001 ) {
			return 0;
		}
		return ( $a['time'] < $b['time'] ) ? -1 : 1;
	} );

	return array(
		'meta'  => $meta,
		'lines' => $lines,
	);
}

function lrc_player_format_time( $seconds ) {
	$minutes = (int) floor( $seconds / 60 );
	$secs    = $seconds - ( $minutes * 60 );
	return sprintf( '%02d:%05.2f', $minutes, $secs );
}

function lrc_player_html( $raw, $title = '', $artist = '', $theme = 'gufeng' ) {
	$parsed = lrc_player_parse_lrc( $raw );
	if ( empty( $parsed['lines'] ) ) {
		return '';
	}

	$theme = strtolower( (string) $theme );
	$theme = in_array( $theme, array( 'gufeng', 'light', 'dark' ), true ) ? $theme : 'gufeng';

	$title  = trim( (string) $title );
	$artist = trim( (string) $artist );
	if ( '' === $title && ! empty( $parsed['meta']['ti'] ) ) {
		$title = $parsed['meta']['ti'];
	}
	if ( '' === $artist && ! empty( $parsed['meta']['ar'] ) ) {
		$artist = $parsed['meta']['ar'];
	}

	if ( $artist && $title ) {
		$filename = $artist . ' - ' . $title . '.lrc';
	} elseif ( $title ) {
		$filename = $title . '.lrc';
	} elseif ( $artist ) {
		$filename = $artist . '.lrc';
	} else {
		$filename = 'lyrics.lrc';
	}
	$data = wp_json_encode( array(
		'lrc'      => lrc_player_normalize_lrc( $raw ),
		'title'    => $title,
		'artist'   => $artist,
		'filename' => $filename,
	), JSON_HEX_TAG | JSON_UNESCAPED_UNICODE );

	$meta_labels = array(
		'ti' => '曲名', 'ar' => '演唱', 'al' => '专辑', 'by' => '制作',
	);
	$html = '<div class="gf-lyrics lrc-theme-' . esc_attr( $theme ) . '" data-gf-lyrics data-lrc-theme="' . esc_attr( $theme ) . '">';
	$html .= '<div class="gf-lyrics-head"><span>歌词 · 试听同步</span><span class="gf-lyrics-actions">';
	$html .= '<button type="button" class="gf-lyrics-toggle" aria-label="显示或隐藏时间轴">时间轴</button>';
	$html .= '<button type="button" class="gf-lrc-download" aria-label="下载 LRC 歌词文件">下载 LRC</button>';
	$html .= '</span></div>';
	$html .= '<div class="gf-lyrics-body">';

	foreach ( $meta_labels as $key => $label ) {
		if ( ! empty( $parsed['meta'][ $key ] ) ) {
			$html .= '<p class="gf-lyric-meta">' . esc_html( $label . '：' . $parsed['meta'][ $key ] ) . '</p>';
		}
	}
	foreach ( $parsed['lines'] as $line ) {
		$html .= '<p class="gf-lyric-line" data-time="' . esc_attr( sprintf( '%.2f', $line['time'] ) ) . '">'
			. '<span class="gf-lyric-time">' . esc_html( lrc_player_format_time( $line['time'] ) ) . '</span>'
			. '<span class="gf-lyric-text">' . esc_html( $line['text'] ) . '</span></p>';
	}
	$html .= '</div>';
	$html .= '<script type="application/json" class="gf-lrc-data">' . $data . '</script>';
	$html .= '</div>';
	return $html;
}

/* ---------------------------------------------------------------
 * 短代码：[wy] / [lrc]（[mp3] 由主题提供）
 * ------------------------------------------------------------- */
function lrc_player_wy_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts( array( 'auto' => '0' ), $atts, 'wy' );
	$id   = absint( trim( (string) $content ) );
	if ( ! $id ) {
		return '<p class="gf-lyrics-empty">请填写网易云音乐 ID，例如：[wy]123456789[/wy]</p>';
	}
	$note = '试听资源来自网易云音乐 · <a href="' . esc_url( 'https://music.163.com/#/song?id=' . $id )
		. '" target="_blank" rel="noopener">打开原曲页面</a>';
	return lrc_player_audio_html( lrc_player_netease_url( $id ), $note, '1' === (string) $atts['auto'] || lrc_player_global_autoplay() );
}
add_shortcode( 'wy', 'lrc_player_wy_shortcode' );

/* B站视频当音源：画面默认隐藏，可用 show=1 显示 */
function lrc_player_bili_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts( array(
		'page' => '1',
		'show' => '0',
		'auto' => '0',
	), $atts, 'bili' );
	$id = lrc_player_parse_bili_id( $content );
	if ( '' === $id ) {
		return '<p class="gf-lyrics-empty">请填写 B 站 BV 号，例如：[bili]BV1xx411c7mD[/bili]</p>';
	}
	return lrc_player_bili_html(
		$id,
		$atts['page'],
		'1' === (string) $atts['show'],
		'1' === (string) $atts['auto'] || lrc_player_global_autoplay()
	);
}
add_shortcode( 'bili', 'lrc_player_bili_shortcode' );

function lrc_player_lrc_shortcode( $atts, $content = null ) {
	$atts = shortcode_atts( array(
		'src'    => '',
		'wy'     => '',
		'bvid'   => '',
		'show'   => '0',
		'title'  => '',
		'artist' => '',
		'theme'  => 'gufeng',
		'auto'   => '0',
	), $atts, 'lrc' );

	$raw = trim( (string) $content );
	if ( '' === $raw ) {
		return '<p class="gf-lyrics-empty">请在 [lrc] 与 [/lrc] 之间粘贴 LRC 歌词，例如：[lrc][00:12.34]歌词内容[/lrc]</p>';
	}

	$theme = strtolower( trim( (string) $atts['theme'] ) );
	$theme = in_array( $theme, array( 'gufeng', 'light', 'dark' ), true ) ? $theme : 'gufeng';

	$src     = trim( (string) $atts['src'] );
	$wy      = absint( $atts['wy'] );
	$note    = '';
	$bili_id = lrc_player_parse_bili_id( $atts['bvid'] );
	if ( '' === $bili_id ) {
		$bili_id = lrc_player_parse_bili_id( $src );
	}
	if ( '' !== $bili_id ) {
		$src = '';
	}

	if ( $wy && '' === $bili_id ) {
		$src  = lrc_player_netease_url( $wy );
		$note = '试听资源来自网易云音乐 · <a href="' . esc_url( 'https://music.163.com/#/song?id=' . $wy )
			. '" target="_blank" rel="noopener">打开原曲页面</a>';
	} elseif ( '' === $src && '' === $bili_id ) {
		$post_content = function_exists( 'get_the_content' ) ? get_the_content() : '';
		if ( function_exists( 'has_shortcode' ) && has_shortcode( $post_content, 'bili' ) ) {
			$src = ''; // 正文已有 [bili] 播放器，歌词与它联动
		} elseif ( function_exists( 'has_shortcode' )
			&& ( has_shortcode( $post_content, 'mp3' ) || has_shortcode( $post_content, 'wy' ) ) ) {
			$src = ''; // 已有独立播放器，歌词与它联动，不再重复渲染
		} else {
			$found_bili = lrc_player_find_bili_id( $post_content );
			if ( '' !== $found_bili ) {
				$bili_id = $found_bili;
			} else {
				$src = lrc_player_find_audio_url( $post_content );
			}
		}
	}

	$html = '<div class="gf-song lrc-theme-' . esc_attr( $theme ) . '" data-gf-song data-lrc-theme="' . esc_attr( $theme ) . '">';
	if ( '' !== trim( (string) $atts['title'] ) ) {
		$html .= '<h3 class="gf-song-title">' . esc_html( $atts['title'] ) . '</h3>';
	}
	if ( '' !== $bili_id ) {
		$html .= lrc_player_bili_html(
			$bili_id,
			1,
			'1' === (string) $atts['show'],
			'1' === (string) $atts['auto'] || lrc_player_global_autoplay()
		);
	} elseif ( '' !== $src ) {
		$html .= lrc_player_is_audio_url( $src )
			? lrc_player_audio_html( $src, $note, '1' === (string) $atts['auto'] || lrc_player_global_autoplay() )
			: lrc_player_listen_link_html( $src, '前往试听页面' );
	}
	$html .= lrc_player_html( $raw, $atts['title'], $atts['artist'], $theme );
	$html .= '</div>';
	return $html;
}
add_shortcode( 'lrc', 'lrc_player_lrc_shortcode' );

/**
 * 清理 [lrc] 之前游离的 LRC 元信息行，避免以纯文本显示在文章里。
 */
add_filter( 'the_content', 'lrc_player_tidy_orphan_meta', 8 );
function lrc_player_tidy_orphan_meta( $content ) {
	if ( ! function_exists( 'has_shortcode' ) || ! has_shortcode( $content, 'lrc' ) ) {
		return $content;
	}
	return preg_replace( '/(?:\A|\n)(?:[ \t]*\[(?:ar|ti|al|by|offset)\s*:[^\]]*\][ \t]*(?:\n|<br\s*\/?>[ \t]*))+(?=\[lrc)/i', "\n", $content );
}

/**
 * 正文有试听链接但没有任何播放器短代码时，补一个试听入口。
 */
add_filter( 'the_content', 'lrc_player_auto_audio_player', 9 );
function lrc_player_auto_audio_player( $content ) {
	if ( is_admin() || is_feed() || ( ! is_single() && ! is_page() ) ) {
		return $content;
	}
	if ( has_shortcode( $content, 'lrc' ) || has_shortcode( $content, 'mp3' )
		|| has_shortcode( $content, 'wy' ) || has_shortcode( $content, 'bili' ) ) {
		return $content;
	}

	$bili_id = lrc_player_find_bili_id( $content );
	if ( '' !== $bili_id ) {
		return $content . lrc_player_bili_html( $bili_id, 1, false, lrc_player_global_autoplay() );
	}

	$src = lrc_player_find_audio_url( $content );
	if ( '' !== $src ) {
		return $content . lrc_player_audio_html( $src, '', lrc_player_global_autoplay() );
	}
	if ( preg_match( '/(?:试听|试听链接)[^\n]{0,60}?(https?:\/\/[^\s<>"\']+)/iu', $content, $m ) ) {
		return $content . lrc_player_listen_link_html( $m[1] );
	}
	return $content;
}
