<?php

namespace CacheParty\Assets;

if ( ! defined( 'ABSPATH' ) ) exit;

if ( ! defined( 'WP_CLI' ) || ! WP_CLI ) {
    return;
}

class CLI_Assets {

    const GENERATION_MOVED = 'Critical CSS is now generated off-site with Complete SEO\'s ART skill shared/skills/page-speed/critical-css.md.';

    /**
     * Retired in 1.5.0: critical CSS is now generated off-site.
     *
     * Kept registered so old runbooks and muscle memory get a pointer
     * instead of "not a registered wp command". Accepts and ignores any
     * arguments, then exits with an error.
     *
     * @subcommand generate-critical
     */
    public function generate_critical( $args, $assoc_args ) {
        \WP_CLI::error( self::GENERATION_MOVED );
    }

    /**
     * List all page templates in the active theme with sample URLs and critical CSS status.
     *
     * ## EXAMPLES
     *
     *     wp cache-party list-templates
     *
     * @subcommand list-templates
     */
    public function list_templates( $args, $assoc_args ) {
        $templates = Critical_CSS::discover_templates();

        if ( empty( $templates ) ) {
            \WP_CLI::log( 'No templates found.' );
            return;
        }

        $all_meta = get_option( 'cache_party_critical_meta', [] );

        \WP_CLI::log( '' );
        \WP_CLI::log( 'Theme Templates' );
        \WP_CLI::log( str_repeat( '-', 90 ) );

        foreach ( $templates as $t ) {
            $status = $t['has_critical_css'] ? 'YES' : ' - ';
            $meta   = $all_meta[ $t['slug'] ] ?? [];
            $age    = '';

            if ( ! empty( $meta['generated_at'] ) ) {
                $gen_time = strtotime( $meta['generated_at'] );
                $days     = round( ( time() - $gen_time ) / DAY_IN_SECONDS );
                $age      = $days === 0 ? 'today' : $days . 'd ago';
                if ( $days > 30 ) {
                    $age = '** ' . $age . ' (stale)';
                }
            }

            $url_short = $t['sample_url'] ? preg_replace( '#^https?://[^/]+#', '', $t['sample_url'] ) : '(no URL)';

            \WP_CLI::log( sprintf(
                '  [%s] %-18s %3d pages  %-30s  %s',
                $status,
                $t['slug'],
                $t['count'],
                $url_short,
                $age
            ) );
        }

        \WP_CLI::log( '' );
        \WP_CLI::log( '  [YES] = critical CSS generated, [ - ] = not yet generated' );
        \WP_CLI::log( '  Generate off-site: ART skill shared/skills/page-speed/critical-css.md' );
        \WP_CLI::log( '' );
    }

    /**
     * List generated critical CSS files with metadata.
     *
     * ## EXAMPLES
     *
     *     wp cache-party list-critical
     *
     * @subcommand list-critical
     */
    public function list_critical( $args, $assoc_args ) {
        $templates = Critical_CSS::list_templates();

        if ( empty( $templates ) ) {
            \WP_CLI::log( 'No critical CSS files found.' );
            return;
        }

        $all_meta = get_option( 'cache_party_critical_meta', [] );

        \WP_CLI::log( '' );
        \WP_CLI::log( 'Generated Critical CSS' );
        \WP_CLI::log( str_repeat( '-', 70 ) );

        foreach ( $templates as $t ) {
            $meta      = $all_meta[ $t['template'] ] ?? [];
            $generated = $meta['generated_at'] ?? 'unknown';
            $dims      = ! empty( $meta['dimensions'] ) ? implode( ', ', $meta['dimensions'] ) : 'unknown';

            \WP_CLI::log( sprintf(
                '  %-18s %6s   viewports: %-30s  generated: %s',
                $t['template'],
                size_format( $t['size'] ),
                $dims,
                $generated
            ) );
        }

        \WP_CLI::log( '' );
    }

    /**
     * Delete critical CSS for a template.
     *
     * ## OPTIONS
     *
     * --template=<template>
     * : Template slug to delete.
     *
     * ## EXAMPLES
     *
     *     wp cache-party delete-critical --template=front-page
     *
     * @subcommand delete-critical
     */
    public function delete_critical( $args, $assoc_args ) {
        $template = $assoc_args['template'] ?? '';
        if ( ! $template ) {
            \WP_CLI::error( 'Please provide --template.' );
            return;
        }

        Critical_CSS::delete_critical_css( $template );
        \WP_CLI::success( sprintf( 'Deleted critical CSS for "%s".', $template ) );
    }
}
