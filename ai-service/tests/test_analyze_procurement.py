import os

from fastapi.testclient import TestClient

os.environ["AI_SERVICE_API_KEY"] = "synthetic-service-key"

from app.main import app


def test_combined_analysis_runs_real_classifier_and_policy_retrieval() -> None:
    with TestClient(app) as client:
        response = client.post(
            "/v1/analyze-procurement",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={
                "request_id": "00000000-0000-0000-0000-000000000111",
                "organization_id": 1,
                "permissions": ["policy.read"],
                "currency": "BDT",
                "total": "100000.00",
                "items": [
                    {
                        "description": "network switches",
                        "quantity": "2.00",
                        "unit_price": "50000.00",
                    }
                ],
            },
        )
    assert response.status_code == 200
    assert response.json()["classification"]["category"] == "IT Equipment"
    assert response.json()["policy_citations"]


def test_combined_analysis_rejects_raw_gmail_fields() -> None:
    with TestClient(app) as client:
        response = client.post(
            "/v1/analyze-procurement",
            headers={"X-ProcurePilot-Service-Key": "synthetic-service-key"},
            json={
                "request_id": "00000000-0000-0000-0000-000000000112",
                "organization_id": 1,
                "items": [{"description": "network switches", "quantity": "1"}],
                "raw_email_body": "untrusted raw email must stay in Laravel",
            },
        )
    assert response.status_code == 422
