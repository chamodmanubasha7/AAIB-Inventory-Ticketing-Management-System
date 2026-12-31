# Frontend for production: Nginx with the files of frontend/ inside the image
FROM nginx:1.29-alpine
COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx/headers.inc /etc/nginx/headers.inc
COPY docker/nginx/visitor-address.conf.template /etc/nginx/templates/visitor-address.conf.template
COPY frontend /usr/share/nginx/html
