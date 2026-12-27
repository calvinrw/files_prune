#!/usr/bin/env bash
# SPDX-FileCopyrightText: 2026 Calvin Walden
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Build build/files_prune.tar.gz, which can be extracted into the apps folder of Nextcloud.
# Needs Linux, Node and npm. Pass a tag such as v1.2.3 to check that the versions match it.
set -euo pipefail
cd "$(dirname "$0")/.."

version=$(sed -n 's:.*<version>\(.*\)</version>.*:\1:p' appinfo/info.xml)
package_version=$(node -p 'require("./package.json").version')
if [ "$version" != "$package_version" ]; then
	echo "Version in appinfo/info.xml ($version) and package.json ($package_version) differ" >&2
	exit 1
fi
if [ $# -gt 0 ] && [ "$1" != "v$version" ]; then
	echo "Tag $1 does not match version $version" >&2
	exit 1
fi

npm ci --no-fund --no-audit
npm run build

rm -rf build/files_prune build/files_prune.tar.gz build/files_prune.tar.gz.sha256
mkdir -p build/files_prune
cp -R appinfo img js lib templates LICENSE LICENSES README.md AUTHORS.md build/files_prune/

cd build
tar --sort=name --owner=0 --group=0 --numeric-owner --mode='u=rwX,go=rX' -czf files_prune.tar.gz files_prune
sha256sum files_prune.tar.gz > files_prune.tar.gz.sha256
echo "Built files_prune $version"
