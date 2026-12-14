# jantman/docker-glpi

[GLPI](https://glpi-project.org/) on the official [`glpi/glpi`](https://hub.docker.com/r/glpi/glpi)
image, plus one patch: Docker containers reported by an inventory agent keep their image.

Published as `ghcr.io/jantman/docker-glpi` and `jantman/docker-glpi`, tagged on release.

| Tag | GLPI | Base |
|---|---|---|
| `v1.0.0` | 12.0.3 | `glpi/glpi:12.0.3` |
| `v0.1.0` | 10.0.9 | Debian 12, built from the GLPI tarball (retired) |

## The patch

GLPI discards the `image` field of Docker containers (inventoried as virtual machines).
`inventory-docker-hack.patch` adds `Inventory::jantmanDockerHack()` to
`src/Glpi/Inventory/Inventory.php` and calls it in `setData()` right after a legacy
FusionInventory XML inventory is converted to JSON, before schema validation. For each
virtual machine with `vmtype` `docker` and an `image`, it:

* copies `image` into the VM's `comment`, which GLPI keeps;
* if the image has a tag, adds the image as a Software entry (name = image, version = tag,
  publisher `docker`).

The patch is applied with `patch --forward --fuzz=0`, so a GLPI release that changes the
surrounding code fails the build rather than dropping the patch, and nothing else in that
file is overridden.

`tests/docker_hack_test.php` runs inside the built image: it converts a sample
FusionInventory XML the way `setData()` does, runs the patched method, checks the comments
and software entries, and validates the result against the inventory schema. CI runs it on
every push and pull request, and before every release push:

```bash
docker build -t docker-glpi:test .
docker run --rm -v "$PWD/tests:/tests:ro" --entrypoint php docker-glpi:test /tests/docker_hack_test.php
```

## Running it

Everything else is the official image: see its
[documentation](https://github.com/glpi-project/docker-images). It runs as `www-data`
(uid 33), so its four volumes (`/var/glpi/config`, `/var/glpi/files`, `/var/glpi/logs`,
`/var/glpi/marketplace`) must be writable by uid 33.

Set `GLPI_SKIP_AUTOUPDATE=true` unless you want the container to migrate the database on
every start: a GLPI upgrade is a one-way schema change, and is better run by hand after a
backup with `bin/console db:update`.

## Upgrading GLPI

1. Change the `FROM` tag.
2. Rebuild. If the patch no longer applies, regenerate it against the new
   `src/Glpi/Inventory/Inventory.php` (copy it out of the new base image, apply the same
   change, `diff -u`).
3. Run the test, then tag a release.
