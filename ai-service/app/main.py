"""Minimal FastAPI service for the Phase 01 foundation."""

from fastapi import FastAPI

app = FastAPI(
    title="ProcurePilot AI Service",
    version="0.1.0",
    description="Phase 01 health endpoints only; no Gmail or OpenAI access.",
)


@app.get("/health", tags=["health"])
def health() -> dict[str, str]:
    """Report that the HTTP service can respond."""
    return {"status": "ok"}


@app.get("/ready", tags=["health"])
def ready() -> dict[str, str]:
    """Report Phase 01 readiness without claiming a model is loaded."""
    return {"status": "ready", "models": "not_loaded"}
