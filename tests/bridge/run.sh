#!/usr/bin/env bash
set -euo pipefail

test_dir=$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)
repo_root=$(cd -- "$test_dir/../.." && pwd)
fixture_root=$(mktemp -d)
trap 'rm -rf -- "$fixture_root"' EXIT

# Reproduce the Jeedom paths used by the PHP includes with local stubs.
plugin="$fixture_root/plugins/sectoralarm"
mkdir -p "$fixture_root/core/php" "$plugin/core/class" "$plugin/core/python"
touch "$fixture_root/core/php/core.inc.php"

for class in sectoralarm sectoralarmCameraQueue sectoralarmImageStorage sectoralarmRemovalContext; do
  cp -- "$repo_root/core/class/$class.class.php" "$plugin/core/class/"
done

# Only the fake client is installed in this tree.
fixture="$test_dir/python_bridge_fixture.py"
cp -- "$fixture" "$plugin/core/python/sector_client.py"
php "$test_dir/test_python_bridge.php" "$plugin/core/class/sectoralarm.class.php" "$fixture"
