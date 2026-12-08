"""Protected ML-only FastAPI service; it never accesses Gmail or OpenAI."""

from __future__ import annotations

import asyncio
import logging
import os
from contextlib import asynccontextmanager
from pathlib import Path
from uuid import uuid4

from fastapi import Depends, FastAPI, HTTPException, status

from app.contracts import (
    AnalyzeProcurementRequest,
    AnalyzeProcurementResponse,
    ClassifyRequest,
    ClassifyResponse,
    PolicySearchRequest,
    PolicySearchResponse,
)
from app.model_store import LoadedClassifier, load_classifier
from app.policy_rag import PolicyIndex, load_policy_index, search_policies
from app.security import require_service_key

logger = logging.getLogger("procurepilot.ai")
DEFAULT_ARTIFACT_DIR = Path(__file__).resolve().parents[1] / "artifacts"
ARTIFACT_DIR = Path(os.getenv("CLASSIFIER_ARTIFACT_DIR", DEFAULT_ARTIFACT_DIR))
DEFAULT_POLICY_ARTIFACT_DIR = Path(__file__).resolve().parents[1] / "policy_artifacts"
POLICY_ARTIFACT_DIR = Path(os.getenv("POLICY_ARTIFACT_DIR", DEFAULT_POLICY_ARTIFACT_DIR))


@asynccontextmanager
async def lifespan(app: FastAPI):
    try:
        app.state.classifier = load_classifier(ARTIFACT_DIR)
        app.state.classifier_error = None
        logger.info("classifier_loaded version=%s", app.state.classifier.version)
    except RuntimeError as error:
        app.state.classifier = None
        app.state.classifier_error = str(error)
        logger.warning("classifier_unavailable reason=%s", app.state.classifier_error)
    try:
        app.state.policy_index = load_policy_index(POLICY_ARTIFACT_DIR)
        app.state.policy_error = None
        logger.info(
            "policy_index_loaded version=%s",
            app.state.policy_index.metadata["index_version"],
        )
    except RuntimeError as error:
        app.state.policy_index = None
        app.state.policy_error = str(error)
        logger.warning("policy_index_unavailable reason=%s", app.state.policy_error)
    yield

app = FastAPI(
    title="ProcurePilot AI Service",
    version="0.9.0",
    description="ML/RAG endpoints only; no Gmail, OpenAI extraction, or business writes.",
    lifespan=lifespan,
)


@app.get("/health", tags=["health"])
def health() -> dict[str, str]:
    """Report that the HTTP service can respond."""
    return {"status": "ok"}


@app.get("/ready", tags=["health"])
def ready() -> dict[str, str]:
    """Report classifier readiness without exposing artifact paths or errors."""
    if app.state.classifier is None or app.state.policy_index is None:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="models_unavailable",
        )
    return {"status": "ready", "models": "classifier_and_policy_index_loaded"}


@app.post(
    "/v1/classify",
    response_model=ClassifyResponse,
    dependencies=[Depends(require_service_key)],
    tags=["classification"],
)
def classify(request: ClassifyRequest) -> ClassifyResponse:
    """Classify bounded sanitized text with the startup-loaded local artifact."""
    classifier: LoadedClassifier | None = app.state.classifier
    if classifier is None:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="classifier_unavailable",
        )
    request_id = uuid4()
    vectorizer = classifier.pipeline.named_steps["tfidf"]
    if vectorizer.transform([request.text]).nnz == 0:
        logger.info("classification_abstained request_id=%s reason=unknown_vocabulary", request_id)
        return ClassifyResponse(
            request_id=request_id,
            category=None,
            model_version=classifier.version,
            probabilities={},
            confidence=0.0,
            needs_review=True,
            confidence_limitation="No known vocabulary matched; classification abstained.",
        )
    probabilities = classifier.pipeline.predict_proba([request.text])[0]
    labels = classifier.pipeline.classes_
    score_map = {
        str(label): float(score) for label, score in zip(labels, probabilities, strict=True)
    }
    category, confidence = max(score_map.items(), key=lambda score: score[1])
    threshold = float(os.getenv("CLASSIFIER_CONFIDENCE_THRESHOLD", "0.55"))
    needs_review = confidence < threshold
    logger.info(
        "classification_completed request_id=%s category=%s needs_review=%s",
        request_id,
        category,
        needs_review,
    )
    return ClassifyResponse(
        request_id=request_id,
        category=category,
        model_version=classifier.version,
        probabilities=score_map,
        confidence=confidence,
        needs_review=needs_review,
        confidence_limitation=(
            "Synthetic-only model metrics are limited; human review remains required for "
            "low confidence."
        ),
    )


@app.post(
    "/v1/policy-search",
    response_model=PolicySearchResponse,
    dependencies=[Depends(require_service_key)],
    tags=["policy-retrieval"],
)
def policy_search(request: PolicySearchRequest) -> PolicySearchResponse:
    """Return authorization-scoped, cited fictional policy text or abstain."""
    policy_index: PolicyIndex | None = app.state.policy_index
    if policy_index is None:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="policy_index_unavailable",
        )
    threshold = float(os.getenv("POLICY_SIMILARITY_THRESHOLD", "0.30"))
    citations = search_policies(
        policy_index,
        request.question,
        request.organization_id,
        request.permissions,
        threshold=threshold,
    )
    logger.info(
        "policy_search_completed request_id=%s citation_count=%s abstained=%s",
        request.request_id,
        len(citations),
        not citations,
    )
    return PolicySearchResponse(
        request_id=request.request_id,
        index_version=policy_index.metadata["index_version"],
        citations=citations,
        abstained=not citations,
        reason="no_authorized_policy_match" if not citations else None,
    )


@app.post(
    "/v1/analyze-procurement",
    response_model=AnalyzeProcurementResponse,
    dependencies=[Depends(require_service_key)],
    tags=["analysis"],
)
async def analyze_procurement(request: AnalyzeProcurementRequest) -> AnalyzeProcurementResponse:
    """Run classifier and policy retrieval concurrently over extracted fields only."""
    classifier: LoadedClassifier | None = app.state.classifier
    policy_index: PolicyIndex | None = app.state.policy_index
    if classifier is None or policy_index is None:
        raise HTTPException(
            status_code=status.HTTP_503_SERVICE_UNAVAILABLE,
            detail="analysis_unavailable",
        )
    text = " ".join(item.description for item in request.items)

    def classify_sync() -> dict[str, object]:
        probabilities = classifier.pipeline.predict_proba([text])[0]
        scores = {
            str(label): float(score)
            for label, score in zip(classifier.pipeline.classes_, probabilities, strict=True)
        }
        category, confidence = max(scores.items(), key=lambda value: value[1])
        threshold = float(os.getenv("CLASSIFIER_CONFIDENCE_THRESHOLD", "0.55"))
        return {
            "category": category,
            "confidence": confidence,
            "model_version": classifier.version,
            "needs_review": confidence < threshold,
        }

    def retrieve_sync() -> list[dict[str, object]]:
        question = (
            "What quotation and approval policy applies to "
            f"{text} with total {request.total or 0} {request.currency or ''}?"
        )
        return search_policies(policy_index, question, request.organization_id, request.permissions)

    classification, citations = await asyncio.gather(
        asyncio.to_thread(classify_sync), asyncio.to_thread(retrieve_sync)
    )
    logger.info(
        "procurement_analyzed request_id=%s citation_count=%s",
        request.request_id,
        len(citations),
    )
    return AnalyzeProcurementResponse(
        request_id=request.request_id,
        status="analysis_completed",
        classification=classification,
        policy_citations=citations,
        policy_abstained=not citations,
    )
