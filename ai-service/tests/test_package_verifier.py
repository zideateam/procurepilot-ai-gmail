from pathlib import Path

import pytest

from app.package_verifier import verify_model_package


def test_committed_synthetic_model_package_has_verified_hashes() -> None:
    service_root = Path(__file__).resolve().parents[1]
    verified = verify_model_package(service_root)

    assert set(verified) == {
        "artifacts/manifest.json",
        "artifacts/procurement_category_model.joblib",
        "policy_artifacts/index.faiss",
        "policy_artifacts/metadata.json",
    }


def test_package_verifier_rejects_a_missing_manifest(tmp_path: Path) -> None:
    with pytest.raises(RuntimeError, match="model_package_manifest_missing"):
        verify_model_package(tmp_path)
