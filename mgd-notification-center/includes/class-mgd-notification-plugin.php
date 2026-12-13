<?php
defined( 'ABSPATH' ) || exit;

/** Zentraler Einstiegspunkt; hält Initialisierung und Migration bewusst getrennt. */
final class MGD_Notification_Plugin {
    /** Höchstzahl je Liste, gilt auch für „Alle anzeigen“. */
    public const FEED_LIMIT = 30;
    // Updater vom Baukasten, fürs Dashboard
    public static ?\Mgd\NotificationCenter\Kit\Platform\WordPress\Updater $updater = null;

    public static function boot(): void {
        add_action( 'plugins_loaded', array( __CLASS__, 'load' ) );
    }

    public static function activate(): void {
        MGD_Notification_Repository::install();
        add_option( 'mgd_notification_settings', self::default_settings() );
    }

    public static function load(): void {
        $repository = new MGD_Notification_Repository();
        ( new MGD_Notification_Events( $repository ) )->register();
        ( new MGD_Notification_REST( $repository ) )->register();
        ( new MGD_Notification_Renderer( $repository ) )->register();
        ( new MGD_Notification_Admin( $repository ) )->register();
    }

    public static function default_settings(): array {
        return array(
            'placement'           => 'floating-bottom-right',
            'announce_post_types' => array( 'post', 'page', 'product' ),
            'public_limit'        => 8,
            'visible_limit'       => 5,
            'icon'                => 'bell',
        );
    }

    // Konfig Import > gleiche Grenzen wie beim Speichern
    public static function import_clean( array $values ): array {
        $s = array_merge( self::default_settings(), $values );
        $s['visible_limit'] = max( 1, min( self::FEED_LIMIT, (int) $s['visible_limit'] ) );
        $s['icon'] = MGD_Notification_Icons::valid( (string) $s['icon'] );
        return $s;
    }

    public static function settings(): array {
        $settings = wp_parse_args( get_option( 'mgd_notification_settings', array() ), self::default_settings() );
        // Anzahl im Panel immer 1-30
        $settings['visible_limit'] = max( 1, min( self::FEED_LIMIT, (int) $settings['visible_limit'] ) );
        $settings['icon'] = MGD_Notification_Icons::valid( (string) $settings['icon'] );
        return $settings;
    }
}
