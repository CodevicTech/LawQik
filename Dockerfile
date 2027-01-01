FROM node:22-bookworm-slim AS web_runtime
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pdo_pgsql intl mbstring bcmath pcntl gd zip opcache \
    && apt-get update \
    && apt-get install -y --no-install-recommends poppler-utils libstdc++6 redis-server \
    && rm -rf /var/lib/apt/lists/*

COPY --from=web_runtime /usr/local/bin/node /usr/local/bin/node
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app
COPY . .
RUN mkdir -p storage/app/public/object storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && BROADCAST_CONNECTION=log COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && ln -s /app/storage/app/public public/storage

COPY deploy/Caddyfile /etc/frankenphp/Caddyfile
COPY deploy/php.ini /usr/local/etc/php/conf.d/lawqik.ini

ENV BROADCAST_CONNECTION=null LOG_CHANNEL=stderr

HEALTHCHECK NONE

CMD ["sh", "-c", "if [ -n \"$RAILWAY_ENVIRONMENT_ID\" ]; then php artisan migrate --force --path=database/migrations/2027_01_01_000001_add_instant_modes_to_lawyer_profiles.php --path=database/migrations/2027_01_01_004335_create_lawyer_photo_contents_table.php --path=database/migrations/2026_12_18_024440_add_offered_service_ids_to_lawyer_profiles_table.php --path=database/migrations/2026_12_18_032535_add_usernames_and_create_password_reset_challenges.php --path=database/migrations/2026_12_18_042546_add_discovery_details_to_lawyer_profiles_table.php --path=database/migrations/2026_12_20_000001_add_home_business_services.php --path=database/migrations/2026_12_21_000001_add_lawyer_court_details.php --path=database/migrations/2026_12_22_000001_add_document_drafting_services.php --path=database/migrations/2026_12_22_000002_import_bns_english_sections.php --path=database/migrations/2026_12_22_000003_import_bnss_english_sections.php --path=database/migrations/2026_12_23_000001_create_lawyer_service_requests.php --path=database/migrations/2026_12_24_000001_release_closed_consultation_slots.php --path=database/migrations/2026_12_25_000001_create_community_post_reads.php --path=database/migrations/2026_12_26_000001_add_community_reports.php --path=database/migrations/2026_12_27_000001_console_moderation_permission.php --path=database/migrations/2026_12_28_000001_lawyer_controls.php --path=database/migrations/2026_12_29_000001_add_google_subject_to_users.php --path=database/migrations/2026_12_29_085928_add_public_byline_to_community_posts_table.php --path=database/migrations/2026_12_29_100001_expand_business_services_and_chat_fees.php --path=database/migrations/2026_12_29_160000_create_sample_lawyers.php --no-interaction || exit 1; sh /app/deploy/operations.sh & fi; export CADDY_SITE_ADDRESS=\"${CADDY_SITE_ADDRESS:-:${PORT:-80}}\"; API_ORIGIN=http://127.0.0.1:${PORT:-80} HOST=127.0.0.1 PORT=18090 node /app/website/server.js & exec frankenphp run --config /etc/frankenphp/Caddyfile --adapter caddyfile"]
