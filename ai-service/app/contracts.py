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


class PolicySearchRequest(BaseModel):
    """Server-to-server, extracted query only; Laravel derives scope before calling."""

    model_config = ConfigDict(extra="forbid")

    request_id: UUID
    organization_id: int = Field(gt=0)
    permissions: set[str] = Field(min_length=1, max_length=20)
    question: str = Field(
        min_length=3,
        max_length=1000,
        examples=["How many quotations are needed?"],
    )


class PolicyCitation(BaseModel):
    source_id: str
    policy_version: str
    effective_date: str
    section_id: str
    section_title: str
    excerpt: str
    score: float


class PolicySearchResponse(BaseModel):
    request_id: UUID
    index_version: str
    citations: list[PolicyCitation]
    abstained: bool
    reason: str | None = None


class ProcurementLineItem(BaseModel):
    model_config = ConfigDict(extra="forbid")

    description: str = Field(min_length=1, max_length=500)
    quantity: Decimal = Field(gt=0, max_digits=12, decimal_places=2)
    unit_price: Decimal | None = Field(default=None, ge=0, max_digits=14, decimal_places=2)


class AnalyzeProcurementRequest(BaseModel):
    """Phase 11 contract; accepts extracted structured fields only."""

    model_config = ConfigDict(extra="forbid")

    request_id: UUID
    organization_id: int = Field(gt=0)
    permissions: set[str] = Field(default={"policy.read"}, min_length=1, max_length=20)
    department: str | None = Field(default=None, max_length=120)
    supplier: str | None = Field(default=None, max_length=200)
    currency: str | None = Field(default=None, pattern=r"^[A-Z]{3}$")
    total: Decimal | None = Field(default=None, ge=0, max_digits=14, decimal_places=2)
    items: list[ProcurementLineItem] = Field(min_length=1, max_length=100)


class AnalysisClassification(BaseModel):
    category: str | None
    confidence: float
    model_version: str
    needs_review: bool


class AnalyzeProcurementResponse(BaseModel):
    request_id: UUID
    status: str
    classification: AnalysisClassification
    policy_citations: list[PolicyCitation]
    policy_abstained: bool
