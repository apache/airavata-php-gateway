#!/bin/sh
# Creates a throwaway CA and server certificate, then runs both fakes.
set -e
cd /shared
if [ ! -f ca.pem ]; then
    openssl req -x509 -newkey rsa:2048 -nodes -days 365 -subj "/CN=PGA test CA" -keyout ca.key -out ca.pem 2>/dev/null
    openssl req -newkey rsa:2048 -nodes -subj "/CN=fakes" -keyout server.key -out server.csr 2>/dev/null
    printf 'subjectAltName=DNS:fakes,DNS:mail' > san
    openssl x509 -req -in server.csr -CA ca.pem -CAkey ca.key -CAcreateserial -days 365 -extfile san -out server.pem 2>/dev/null
fi
chmod -R a+rwX /shared
cd - >/dev/null
php -d display_errors=stderr -S 0.0.0.0:8080 app/tests/fakes/keycloak.php &
exec php -d display_errors=stderr app/tests/fakes/airavata.php
