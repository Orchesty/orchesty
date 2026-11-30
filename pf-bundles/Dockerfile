FROM --platform=$BUILDPLATFORM node:24-alpine AS node-build

COPY ./help /tmp/help

RUN cd /tmp/help && \
    npm install --no-save gray-matter minisearch && \
    node scripts/build-help.mjs . .dist

FROM --platform=$BUILDPLATFORM hanabosocom/php-base:php-8.5-alpine AS php-build

COPY . .
RUN cd pf-bundles && \
    sed -i -e 's/"symlink": true/"symlink": false/g' composer.json && \
    sed -i -e 's/"symlink": true/"symlink": false/g' composer.lock && \
    composer install -a --no-dev && \
    APP_ENV=prod APP_DEBUG=0 RABBITMQ_DSN=amqp://rabbitmq:5672/ \
    MONGODB_DSN=mongodb://mongo:27017 MONGODB_DB=pipes \
    METRICS_DSN=mongodb://mongo:27017 METRICS_DB=metrics \
    CRON_DSN=cron-api:8080 \
    TOPOLOGY_API_DSN=topology-api:8080 STARTING_POINT_URL=starting-point:8080 \
    FRONTEND_URL=frontend BACKEND_URL=backend JWT_KEY=key \
    ALPHA_INSTANCE_ID=orchesty \
    bin/console cache:warmup

FROM hanabosocom/php-base:php-8.5-alpine

ENV APP_DEBUG=0 APP_ENV=prod PHP_FPM_MAX_CHILDREN=10 PHP_FPM_MAX_REQUESTS=500
ENV INSTALLER_DIRS='["/var/www/topology"]'
COPY pf-bundles/php-local.ini /usr/local/etc/php/conf.d/zz_local.ini
COPY --from=php-build /var/www/pf-bundles .
COPY --from=node-build /tmp/help/.dist ../help/.dist
RUN rm -rf html localhost
RUN mkdir -p /var/lib/nginx/tmp/client_body && \
    chmod -R 774 /var/www/var /var/lib/nginx && \
    chown -R www-data /var/www/var /var/lib/nginx

CMD [ "php-w-nginx.sh" ]
