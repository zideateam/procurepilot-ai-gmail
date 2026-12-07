"""Bounded FastAPI contracts. Raw Gmail/OAuth data is intentionally absent."""

from __future__ import annotations

from decimal import Decimal
from uuid import UUID

from pydantic import BaseModel, ConfigDict, Field


class ClassifyRequest(BaseModel):
    model_config = ConfigDict(extra="forbid")

    text: str = Field(
        min_length=1,
        max_length=4000,
        examples=["purchase network switches for the office"],
    )


class ClassifyResponse(BaseModel):
    request_id: UUID
    category: str | None
    model_version: str
    probabilities: dict[str, float]
    confidence: float
    needs_review: bool
    confidence_limitation: str


class ProcurementLineItem(BaseModel):
    model_config = ConfigDict(extra="forbid")

    description: str = Field(min_length=1, max_length=500)
    quantity: Decimal = Field(gt=0, max_digits=12, decimal_places=2)
    unit_price: Decimal | None = Field(default=None, ge=0, max_digits=14, decimal_places=2)


class AnalyzeProcurementRequest(BaseModel):
    """Reserved Phase 11 contract; accepts extracted structured fields only."""

    model_config = ConfigDict(extra="forbid")

    request_id: UUID
    organization_id: int = Field(gt=0)
    department: str | None = Field(default=None, max_length=120)
    supplier: str | None = Field(default=None, max_length=200)
    currency: str | None = Field(default=None, pattern=r"^[A-Z]{3}$")
    total: Decimal | None = Field(default=None, ge=0, max_digits=14, decimal_places=2)
    items: list[ProcurementLineItem] = Field(default_factory=list, max_length=100)
