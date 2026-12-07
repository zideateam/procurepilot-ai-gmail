from fastapi.testclient import TestClient

from app.main import app

client = TestClient(app)


def test_health_reports_ok() -> None:
    response = client.get("/health")

    assert response.status_code == 200
    assert response.json() == {"status": "ok"}


def test_ready_does_not_claim_models_are_loaded() -> None:
    with TestClient(app) as lifecycle_client:
        response = lifecycle_client.get("/ready")

    assert response.status_code == 200
    assert response.json() == {
        "status": "ready",
        "models": "classifier_and_policy_index_loaded",
    }
