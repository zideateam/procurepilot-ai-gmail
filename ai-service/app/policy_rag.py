"""Local-only MiniLM/FAISS policy retrieval with tenant and permission filtering."""

from __future__ import annotations

import json
import os
import tempfile
from dataclasses import dataclass
from pathlib import Path
from typing import Any

import faiss
import numpy as np
import yaml
from sentence_transformers import SentenceTransformer

MODEL_NAME = "sentence-transformers/paraphrase-multilingual-MiniLM-L12-v2"
MODEL_REVISION = "bf3bf13ab40c3157080a7ab344c831b9ad18b5eb"
INDEX_VERSION = "phase09-fictional-policies-v1"
MODEL_CACHE_ROOT = Path.home() / ".cache" / "huggingface" / "hub"


@dataclass(frozen=True)
class PolicyIndex:
    model: SentenceTransformer
    index: Any
    metadata: dict[str, Any]


def load_embedding_model(*, allow_download: bool = False) -> SentenceTransformer:
    """Load the pinned encoder locally; only an explicit rebuild may download it."""
    snapshot = (
        MODEL_CACHE_ROOT
        / "models--sentence-transformers--paraphrase-multilingual-MiniLM-L12-v2"
        / "snapshots"
        / MODEL_REVISION
    )
    if not snapshot.is_dir():
        if allow_download:
            return SentenceTransformer(MODEL_NAME, revision=MODEL_REVISION)
        raise RuntimeError("policy_embedding_model_not_cached")
    return SentenceTransformer(str(snapshot), local_files_only=True)


def load_policy_documents(policy_dir: Path) -> list[dict[str, Any]]:
    documents: list[dict[str, Any]] = []
    for path in sorted(policy_dir.glob("*.md")):
        raw = path.read_text(encoding="utf-8")
        if not raw.startswith("---\n"):
            raise RuntimeError(f"policy_front_matter_missing:{path.name}")
        _, header, body = raw.split("---\n", 2)
        metadata = yaml.safe_load(header)
        if not isinstance(metadata, dict):
            raise RuntimeError(f"policy_front_matter_invalid:{path.name}")
        for key in ("source_id", "version", "effective_date", "tenant_ids", "required_permissions"):
            if key not in metadata:
                raise RuntimeError(f"policy_metadata_missing:{path.name}:{key}")
        documents.append({"path": path, "metadata": metadata, "body": body.strip()})
    if len(documents) != 7:
        raise RuntimeError("policy_document_count_must_be_seven")
    return documents


def chunk_policies(documents: list[dict[str, Any]]) -> list[dict[str, Any]]:
    chunks: list[dict[str, Any]] = []
    for document in documents:
        sections = document["body"].split("\n## ")
        for number, section in enumerate(sections, start=1):
            section = section.removeprefix("## ").strip()
            title, _, text = section.partition("\n")
            excerpt = " ".join(text.split())
            if not excerpt:
                continue
            chunks.append(
                {
                    **document["metadata"],
                    "section_id": f"{document['metadata']['source_id']}-{number}",
                    "section_title": title.strip(),
                    "text": excerpt,
                }
            )
    if not chunks:
        raise RuntimeError("policy_chunks_missing")
    return chunks


def _atomic_write_json(path: Path, value: dict[str, Any]) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    with tempfile.NamedTemporaryFile(
        "w", encoding="utf-8", dir=path.parent, delete=False
    ) as handle:
        json.dump(value, handle, ensure_ascii=False, indent=2, sort_keys=True)
        temporary = Path(handle.name)
    os.replace(temporary, path)


def build_policy_index(policy_dir: Path, artifact_dir: Path) -> dict[str, Any]:
    documents = load_policy_documents(policy_dir)
    chunks = chunk_policies(documents)
    model = load_embedding_model(allow_download=True)
    vectors = model.encode([chunk["text"] for chunk in chunks], normalize_embeddings=True)
    vectors = np.asarray(vectors, dtype="float32")
    index = faiss.IndexFlatIP(vectors.shape[1])
    index.add(vectors)
    artifact_dir.mkdir(parents=True, exist_ok=True)
    temporary_index = artifact_dir / "index.faiss.tmp"
    faiss.write_index(index, str(temporary_index))
    os.replace(temporary_index, artifact_dir / "index.faiss")
    metadata = {
        "index_version": INDEX_VERSION,
        "model_name": MODEL_NAME,
        "model_revision": MODEL_REVISION,
        "chunk_count": len(chunks),
        "embedding_dimension": int(vectors.shape[1]),
        "chunks": chunks,
    }
    _atomic_write_json(artifact_dir / "metadata.json", metadata)
    return metadata


def load_policy_index(artifact_dir: Path) -> PolicyIndex:
    index_path = artifact_dir / "index.faiss"
    metadata_path = artifact_dir / "metadata.json"
    if not index_path.is_file() or not metadata_path.is_file():
        raise RuntimeError("policy_index_missing")
    metadata = json.loads(metadata_path.read_text(encoding="utf-8"))
    if metadata.get("model_name") != MODEL_NAME or metadata.get("model_revision") != MODEL_REVISION:
        raise RuntimeError("policy_index_model_mismatch")
    index = faiss.read_index(str(index_path))
    chunks = metadata.get("chunks", [])
    if index.ntotal != len(chunks) or index.d != metadata.get("embedding_dimension"):
        raise RuntimeError("policy_index_metadata_mismatch")
    return PolicyIndex(model=load_embedding_model(), index=index, metadata=metadata)


def search_policies(
    policy_index: PolicyIndex,
    question: str,
    organization_id: int,
    permissions: set[str],
    top_k: int = 3,
    threshold: float = 0.30,
) -> list[dict[str, Any]]:
    vector = policy_index.model.encode([question], normalize_embeddings=True)
    scores, positions = policy_index.index.search(
        np.asarray(vector, dtype="float32"), policy_index.index.ntotal
    )
    allowed: list[dict[str, Any]] = []
    for score, position in zip(scores[0], positions[0], strict=True):
        if position < 0 or float(score) < threshold:
            continue
        chunk = policy_index.metadata["chunks"][int(position)]
        if organization_id not in chunk["tenant_ids"]:
            continue
        if not set(chunk["required_permissions"]).issubset(permissions):
            continue
        allowed.append(
            {
                "source_id": chunk["source_id"],
                "policy_version": chunk["version"],
                "effective_date": chunk["effective_date"],
                "section_id": chunk["section_id"],
                "section_title": chunk["section_title"],
                "excerpt": chunk["text"][:800],
                "score": float(score),
            }
        )
        if len(allowed) == top_k:
            break
    return allowed
