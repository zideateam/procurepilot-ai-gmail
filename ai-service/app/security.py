"""Service-to-service authentication for the limited FastAPI boundary."""

from __future__ import annotations

import os
import secrets

from fastapi import Header, HTTPException, status


def require_service_key(x_procurepilot_service_key: str | None = Header(default=None)) -> None:
    expected = os.getenv("AI_SERVICE_API_KEY")
    if not expected:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="service_auth_not_configured",
        )
    if not x_procurepilot_service_key or not secrets.compare_digest(
        x_procurepilot_service_key, expected
    ):
        raise HTTPException(status_code=status.HTTP_401_UNAUTHORIZED, detail="service_auth_invalid")
