"""Startup-only, hash-verified access to the Phase 07 classifier artifact."""

from __future__ import annotations

import hashlib
import json
from dataclasses import dataclass
from pathlib import Path
from typing import Any

import joblib


@dataclass(frozen=True)
class LoadedClassifier:
    pipeline: Any
    manifest: dict[str, Any]
    model_path: Path

    @property
    def version(self) -> str:
        return str(self.manifest["model_version"])


def load_classifier(artifact_dir: Path) -> LoadedClassifier:
    model_path = artifact_dir / "procurement_category_model.joblib"
    manifest_path = artifact_dir / "manifest.json"
    if not model_path.is_file() or not manifest_path.is_file():
        raise RuntimeError("classifier_artifact_missing")
    manifest = json.loads(manifest_path.read_text(encoding="utf-8"))
    actual_hash = hashlib.sha256(model_path.read_bytes()).hexdigest()
    if actual_hash != manifest.get("model_sha256"):
        raise RuntimeError("classifier_artifact_hash_mismatch")
    pipeline = joblib.load(model_path)
    if not hasattr(pipeline, "predict_proba") or not hasattr(pipeline, "classes_"):
        raise RuntimeError("classifier_artifact_invalid")
    return LoadedClassifier(pipeline=pipeline, manifest=manifest, model_path=model_path)
