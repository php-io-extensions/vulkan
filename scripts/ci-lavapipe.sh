#!/bin/bash
# Hosted macOS runners have no reliable Metal device. Select Mesa only for
# the test job, leaving MoltenVK as the installed bottle's runtime implementation.
set -euo pipefail

for formula in mesa vulkan-tools; do
    brew list --versions "$formula" >/dev/null || brew install "$formula"
done
manifests=("$(brew --prefix mesa)"/share/vulkan/icd.d/lvp_icd*.json)
if [[ ${#manifests[@]} != 1 || ! -f "${manifests[0]}" ]]; then
    echo "Expected one Lavapipe ICD manifest in the Mesa keg" >&2
    exit 1
fi

export VK_DRIVER_FILES="${manifests[0]}"
summary=$(vulkaninfo --summary)
echo "$summary"
grep -q DRIVER_ID_MESA_LLVMPIPE <<< "$summary"
echo "VK_DRIVER_FILES=$VK_DRIVER_FILES" >> "$GITHUB_ENV"
