import logging
import os
import shutil
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

os.environ["AI_SERVICE_API_KEY"] = "synthetic-service-key"

from app.main import app
from app.model_store import load_classifier


def test_classifier_serves_real_artifact_prediction_with_authentication() -> None:
    with TestClient(app) as client:
        response = client.post(
            "/v1/classify",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={"text": "purchase network switches and cables for the office"},
        )

    assert response.status_code == 200
    payload = response.json()
    assert payload["category"] == "IT Equipment"
    assert payload["model_version"] == "phase07-synthetic-v1"
    assert payload["confidence"] == 0.22052521724826735
    assert set(payload["probabilities"]) == {
        "IT Equipment",
        "Office Supplies",
        "Maintenance",
        "Facilities",
        "Travel",
        "Services",
    }
    assert payload["needs_review"] is True


def test_classifier_rejects_missing_auth_empty_content_and_unknown_vocabulary() -> None:
    with TestClient(app) as client:
        unauthenticated = client.post("/v1/classify", json={"text": "purchase laptop"})
        empty = client.post(
            "/v1/classify",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={"text": ""},
        )
        unknown = client.post(
            "/v1/classify",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={"text": "qzxv plmokn rtyui"},
        )

    assert unauthenticated.status_code == 401
    assert empty.status_code == 422
    assert unknown.status_code == 200
    assert unknown.json()["category"] is None
    assert unknown.json()["needs_review"] is True


def test_classifier_refuses_requests_when_service_auth_is_not_configured(
    monkeypatch: pytest.MonkeyPatch,
) -> None:
    monkeypatch.delenv("AI_SERVICE_API_KEY")

    with TestClient(app) as client:
        response = client.post(
            "/v1/classify",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={"text": "purchase laptop"},
        )

    assert response.status_code == 503
    assert response.json() == {"detail": "service_auth_not_configured"}


def test_classifier_logs_no_request_text(caplog: pytest.LogCaptureFixture) -> None:
    secret_like_text = "private quotation content must never appear in logs"

    with caplog.at_level(logging.INFO, logger="procurepilot.ai"):
        with TestClient(app) as client:
            response = client.post(
                "/v1/classify",
                headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
                json={"text": secret_like_text},
            )

    assert response.status_code == 200
    assert secret_like_text not in caplog.text


def test_reserved_analyze_contract_forbids_raw_email_data() -> None:
    with TestClient(app) as client:
        rejected = client.post(
            "/v1/analyze-procurement",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={
                "request_id": "00000000-0000-0000-0000-000000000001",
                "organization_id": 1,
                "raw_email": "do not accept this",
            },
        )

    assert rejected.status_code == 422


def test_artifact_loader_handles_missing_and_hash_mismatched_files(tmp_path: Path) -> None:
    with pytest.raises(RuntimeError, match="classifier_artifact_missing"):
        load_classifier(tmp_path)

    artifact_dir = Path(__file__).resolve().parents[1] / "artifacts"
    shutil.copytree(artifact_dir, tmp_path / "copied")
    model_path = tmp_path / "copied" / "procurement_category_model.joblib"
    model_path.write_bytes(model_path.read_bytes() + b"changed")

    with pytest.raises(RuntimeError, match="classifier_artifact_hash_mismatch"):
        load_classifier(tmp_path / "copied")
