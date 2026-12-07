"""Verify the committed, synthetic classifier and RAG assets before use."""

from __future__ import annotations

import hashlib
import json
from pathlib import Path


def verify_model_package(service_root: Path) -> dict[str, str]:
    """Return the declared asset hashes or raise a safe, non-secret error."""
    manifest_path = service_root / "artifacts" / "package_manifest.json"
    if not manifest_path.is_file():
        raise RuntimeError("model_package_manifest_missing")

    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    assets = manifest.get("assets")
    if not isinstance(assets, dict) or not assets:
        raise RuntimeError("model_package_manifest_invalid")

    verified: dict[str, str] = {}
    for relative_path, expected_hash in assets.items():
        if not isinstance(relative_path, str) or not isinstance(expected_hash, str):
            raise RuntimeError("model_package_manifest_invalid")
        path = service_root / relative_path
        if not path.is_file():
            raise RuntimeError("model_package_asset_missing")
        actual_hash = hashlib.sha256(path.read_bytes()).hexdigest()
        if actual_hash != expected_hash:
            raise RuntimeError("model_package_asset_hash_mismatch")
        verified[relative_path] = actual_hash
    return verified
