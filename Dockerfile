# GLPI on the official image, plus the Docker inventory patch.
#
# The patch is a unified diff applied with zero fuzz: when an upstream release
# changes the code around it, the build fails instead of the patch being
# silently dropped or upstream fixes to the file being silently reverted.
FROM glpi/glpi:12.0.3

USER root
COPY inventory-docker-hack.patch /tmp/inventory-docker-hack.patch
RUN patch --forward --fuzz=0 --batch -p1 -d /var/www/glpi < /tmp/inventory-docker-hack.patch \
    && rm /tmp/inventory-docker-hack.patch \
    && php -l /var/www/glpi/src/Glpi/Inventory/Inventory.php
USER www-data
