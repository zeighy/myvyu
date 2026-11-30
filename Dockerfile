FROM zeighy/alpine-nginx-php-pdo-sqlite@sha256:ae846792f96ff62f90c3d15fda10eebe1f514033160b2636cbb376124c7b5cfe

WORKDIR /var/www/html

# Replace default single-port Nginx config with dual-port Display (:8080) & Admin (:8081)
RUN rm -f /etc/nginx/http.d/default.conf
COPY docker/nginx-myvyu.conf /etc/nginx/http.d/myvyu.conf
COPY docker/entrypoint.sh /usr/local/bin/myvyu-entrypoint.sh
RUN chmod +x /usr/local/bin/myvyu-entrypoint.sh

# Copy application code
COPY app /var/www/html/app
COPY views /var/www/html/views
COPY public_display /var/www/html/public_display
COPY public_admin /var/www/html/public_admin

# Prepare persistent SQLite data directory owned by php-fpm user (nobody)
RUN mkdir -p /var/www/data && chown -R nobody:nobody /var/www/data && chmod 750 /var/www/data

ENV MYVYU_DATA_DIR=/var/www/data \
    MYVYU_DISPLAY_PORT=8080 \
    MYVYU_ADMIN_PORT=8081 \
    TZ=America/New_York

EXPOSE 8080 8081

ENTRYPOINT ["/usr/local/bin/myvyu-entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]
