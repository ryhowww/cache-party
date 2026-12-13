<?php

namespace CacheParty\Assets;

if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * CSS processing for the output buffer.
 *
 * Handles delete-by-keyword AND defer via media="print" onload on
 * <link> stylesheets. Inline <style> blocks that match defer keywords
 * go into a noscript for the interaction loader. Styles kept in <head>
 * are gathered before </head>, with the critical CSS block last.
 */
class CSS_Deferral {

    private $settings;
    private $deferred_links   = '';
    private $deferred_inlines = '';
    private $head_styles      = '';
    private $critical_css     = '';

    public function __construct( $settings ) {
        $this->settings = $settings;
    }

    public function process_buffer( $content ) {
        if ( strpos( $content, '</body>' ) === false ) {
            return $content;
        }

        return $this->process_standalone( $content );
    }

    /**
     * Full CSS deferral pipeline: delete + defer.
     * <link> stylesheets get media="print" onload (non-render-blocking).
     * Inline <style> blocks go into noscript for interaction loader.
     */
    private function process_standalone( $content ) {
        $this->deferred_links   = '';
        $this->deferred_inlines = '';
        $this->head_styles      = '';
        $this->critical_css     = '';

        // The critical CSS block (Critical_CSS::inline_critical_css(), printed
        // at wp_head priority 2) stands in for the deferred bundle, which loads
        // at the end of <body> after every style kept in <head>. Kept in
        // document order it would come FIRST among those styles and lose the
        // cascade ties the bundle wins (gibraltarus.com: mobile menu open and
        // header 60px too tall until the bundle loaded). Lift it out whole,
        // <!--noptimize--> wrappers and trailing newline included, and put it
        // back LAST, right before </head>.
        if ( strpos( $content, '</head>' ) !== false ) {
            $lifted = preg_replace_callback(
                '#(?:<!--noptimize-->)?<style id="cp-critical-css"[^>]*>.*?</style>(?:<!--/noptimize-->)?\n?#s',
                function( $m ) {
                    $this->critical_css = $m[0];
                    return '';
                },
                $content,
                1
            );
            if ( null !== $lifted ) {
                $content = $lifted;
            } else {
                $this->critical_css = '';
            }
        }

        $delete_kw = $this->keywords_from_setting( 'css_delete_keywords' );
        $defer_kw  = $this->keywords_from_setting( 'css_defer_keywords' );
        $except_kw = $this->keywords_from_setting( 'css_defer_except' );

        $delete_kw = apply_filters( 'cp_delete_style_kw', $delete_kw );
        $defer_kw  = apply_filters( 'cp_defer_style_kw', $defer_kw );
        $except_kw = apply_filters( 'cp_defer_style_except_kw', $except_kw );

        $content = preg_replace_callback(
            '#(<style[^>]*>.*</style>)|(<link[^>]*stylesheet[^>]*>)#Usmi',
            function( $matches ) use ( $delete_kw, $defer_kw, $except_kw ) {
                return $this->process_style( $matches, $delete_kw, $defer_kw, $except_kw );
            },
            $content
        );

        $content = str_replace( '</head>', "\r\n" . $this->head_styles . "\r\n" . '</head>', $content );

        if ( $this->critical_css !== '' ) {
            $head_end = strpos( $content, '</head>' );
            $content  = substr_replace( $content, $this->critical_css, $head_end, 0 );
        }

        $before_body = '';
        if ( $this->deferred_links !== '' ) {
            // Debounced resize after deferred CSS loads — forces page builders
            // (WPBakery, Elementor, etc.) to recalculate JS-driven layouts that
            // depend on container dimensions set by the now-applied CSS.
            $before_body .= '<script data-cp-skip>window.cpCssReflow=function(){clearTimeout(window.cpRT);window.cpRT=setTimeout(function(){dispatchEvent(new Event("resize"))},50)}</script>';
            $before_body .= "\r\n" . $this->deferred_links;
        }
        if ( $this->deferred_inlines !== '' ) {
            $before_body .= '<noscript id="deferred-styles">' . "\r\n" . $this->deferred_inlines . "\r\n" . '</noscript>';
        }

        if ( $before_body !== '' ) {
            $content = str_replace( '</body>', $before_body . '</body>', $content );
        }

        return $content;
    }

    private function process_style( $matches, $delete_kw, $defer_kw, $except_kw ) {
        $tag    = $matches[0];
        $inline = $matches[1] ?? '';
        $link   = $matches[2] ?? '';

        if ( strpos( $tag, 'data-cp-skip' ) !== false ) {
            $this->head_styles .= $tag;
            return '';
        }

        foreach ( $delete_kw as $kw ) {
            if ( $kw !== '' && ( stripos( $inline, $kw ) !== false || stripos( $link, $kw ) !== false ) ) {
                return '';
            }
        }

        // Defer keywords populated → allowlist mode: only defer matching.
        if ( ! empty( $defer_kw ) ) {
            foreach ( $defer_kw as $kw ) {
                if ( $kw !== '' && ( stripos( $inline, $kw ) !== false || stripos( $link, $kw ) !== false ) ) {
                    $this->defer_tag( $tag, $link );
                    return '';
                }
            }
            // Didn't match any defer keyword — keep in head.
            $this->head_styles .= $tag;
            return '';
        }

        // Except keywords populated → blocklist mode: defer all except matching.
        if ( ! empty( $except_kw ) ) {
            foreach ( $except_kw as $kw ) {
                if ( $kw !== '' && ( stripos( $inline, $kw ) !== false || stripos( $link, $kw ) !== false ) ) {
                    $this->head_styles .= $tag;
                    return '';
                }
            }
        }

        // Both empty, or except didn't match → defer everything.
        $this->defer_tag( $tag, $link );
        return '';
    }

    private function defer_tag( $tag, $link ) {
        if ( $link !== '' ) {
            $media = 'all';
            if ( preg_match( '/\bmedia=["\']([^"\']+)["\']/i', $link, $m ) ) {
                $media = $m[1];
            }

            $deferred = preg_replace( '/\bmedia=["\'][^"\']*["\']/i', '', $link );
            $deferred = str_replace(
                '<link',
                '<link media="print" onload="this.onload=null;this.media=\'' . esc_attr( $media ) . '\';if(window.cpCssReflow)cpCssReflow()"',
                $deferred
            );

            $this->deferred_links .= "\r\n" . $deferred;
        } else {
            $this->deferred_inlines .= "\r\n" . $tag;
        }
    }

    private function keywords_from_setting( $key ) {
        $value = $this->settings[ $key ] ?? '';
        return array_filter( array_map( 'trim', explode( "\n", $value ) ) );
    }
}
