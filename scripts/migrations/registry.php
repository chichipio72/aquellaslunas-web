<?php

declare(strict_types=1);

return [
    [
        'id'=>'20261206_widget_photo_publications',
        'mode'=>'manual',
        'blocks_tasks'=>false,
        'checksum_file'=>__DIR__.'/widget-photo-publications.sql',
        'run'=>static function(PDO $connection): void {
            require_once __DIR__.'/create-widget-photo-publications.php';
            runWidgetPhotoPublicationsMigration($connection);
        },
    ],
    [
        'id'=>'20261206_widget_photos',
        'mode'=>'manual',
        'blocks_tasks'=>false,
        'checksum_file'=>__DIR__.'/widget-photos.sql',
        'run'=>static function(PDO $connection): void {
            require_once __DIR__.'/create-widget-photos.php';
            runWidgetPhotosMigration($connection);
        },
    ],
    [
        'id'=>'20261206_assistant_registry',
        'mode'=>'manual',
        'blocks_tasks'=>false,
        'checksum_file'=>__DIR__.'/assistant-registry.sql',
        'run'=>static function(PDO $connection): void {
            require_once __DIR__.'/create-assistant-registry.php';
            runAssistantRegistryMigration($connection);
        },
    ],
    [
        'id' => '20261121_content_products',
        'mode' => 'manual',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/create-content-products.php',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-content-products.php';
            runContentProductsMigration($connection);
        },
    ],
    [
        'id' => '20260804_web_push_astronomy_config',
        'mode' => 'automatic',
        'blocks_tasks' => true,
        'checksum_file' => __DIR__ . '/web-push-astronomy-config.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-web-push-astronomy-config.php';
            runWebPushAstronomyConfigMigration($connection);
        },
    ],
    [
        'id' => '20260805_web_push_notification_types',
        'mode' => 'automatic',
        'blocks_tasks' => true,
        'checksum_file' => __DIR__ . '/web-push-notification-types.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-web-push-notification-types.php';
            runWebPushNotificationTypesMigration($connection);
        },
    ],
    [
        'id' => '20260805_astronomy_request_log',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/astronomy-request-log.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-astronomy-request-log.php';
            runAstronomyRequestLogMigration($connection);
        },
    ],
    [
        'id' => '20260808_web_push_astronomy_event_types',
        'mode' => 'automatic',
        'blocks_tasks' => true,
        'checksum_file' => __DIR__ . '/web-push-astronomy-event-types.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-web-push-astronomy-event-types.php';
            runWebPushAstronomyEventTypesMigration($connection);
        },
    ],
    [
        'id' => '20260808_web_push_support_id',
        'mode' => 'automatic',
        'blocks_tasks' => true,
        'checksum_file' => __DIR__ . '/web-push-support-id.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-web-push-support-id.php';
            runWebPushSupportIdMigration($connection);
        },
    ],
    [
        'id' => '20260817_site_menu_configuration',
        'mode' => 'automatic',
        'blocks_tasks' => true,
        'checksum_file' => __DIR__ . '/site-menu-configuration.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-site-menu-configuration.php';
            runSiteMenuConfigurationMigration($connection);
        },
    ],
    [
        'id' => '20260819_eclipse_widget_template_storage',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/eclipse-widget-template-storage.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-eclipse-widget-template-storage.php';
            runEclipseWidgetTemplateStorageMigration($connection);
        },
    ],
    [
        'id' => '20260820_photography_editorial',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/photography-editorial.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-photography-editorial.php';
            runPhotographyEditorialMigration($connection);
        },
    ],
    [
        'id' => '20260820_photography_editorial_v1_seeds',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/photography-editorial-v1-seeds.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-photography-editorial-v1-seeds.php';
            runPhotographyEditorialV1SeedsMigration($connection);
        },
    ],
    [
        'id' => '20260821_photography_simulated_directional_twilight',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/photography-simulated-directional-twilight.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-photography-simulated-directional-twilight.php';
            runPhotographySimulatedDirectionalTwilightMigration($connection);
        },
    ],
    [
        'id' => '20260822_satellite_stations_menu',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/satellite-stations-menu.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/add-satellite-stations-menu.php';
            runSatelliteStationsMenuMigration($connection);
        },
    ],
    [
        'id' => '20260823_sources_credits_menu',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/sources-credits-menu.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/add-sources-credits-menu.php';
            runSourcesCreditsMenuMigration($connection);
        },
    ],
    [
        'id' => '20260906_lunar_scene_presets',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/lunar-scene-presets.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-lunar-scene-presets.php';
            runLunarScenePresetsMigration($connection);
        },
    ],
    [
        'id' => '20260906_publish_lunar_nodes',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/publish-lunar-nodes.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/publish-lunar-nodes.php';
            runPublishLunarNodesMigration($connection);
        },
    ],
    [
        'id' => '20260907_moonrise_title_template',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/update-moonrise-title-template.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/update-moonrise-title-template.php';
            runUpdateMoonriseTitleTemplateMigration($connection);
        },
    ],
    [
        'id' => '20261024_web_push_local_slots',
        'mode' => 'automatic',
        'blocks_tasks' => true,
        'checksum_file' => __DIR__ . '/create-web-push-local-slots.php',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-web-push-local-slots.php';
            runWebPushLocalSlotsMigration($connection);
        },
    ],
    [
        'id' => '20261031_android_services',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/android-services.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-android-services.php';
            runAndroidServicesMigration($connection);
        },
    ],
    [
        'id' => '20261101_android_comments',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/android-comments.sql',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-android-comments.php';
            runAndroidCommentsMigration($connection);
        },
    ],
    [
        'id' => '20261108_content_topics',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/create-content-topics.php',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/create-content-topics.php';
            runContentTopicsMigration($connection);
        },
    ],
    [
        'id' => '20261108_content_topics_conservative',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/curate-content-topics-conservative.php',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/curate-content-topics-conservative.php';
            runContentTopicsConservativeMigration($connection);
        },
    ],
    [
        'id' => '20261109_star_map_menu',
        'mode' => 'manual', // Local task must not write the shared menu database.
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/register-star-map-menu.php',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/register-star-map-menu.php';
            runStarMapMenuMigration($connection);
        },
    ],
    [
        'id' => '20261129_android_app_menu',
        'mode' => 'automatic',
        'blocks_tasks' => false,
        'checksum_file' => __DIR__ . '/register-android-app-menu.php',
        'run' => static function (PDO $connection): void {
            require_once __DIR__ . '/register-android-app-menu.php';
            runAndroidAppMenuMigration($connection);
        },
    ],
];
