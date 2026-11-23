# Production web server for Notification: Nginx with public/ baked in (no code volume).
# Build context: notification/
FROM nginx:1.30-alpine

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY public /var/www/html/public
