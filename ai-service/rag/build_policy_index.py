"""Build the local fictional-policy FAISS index using the pinned MiniLM model."""

from __future__ import annotations

import argparse
from pathlib import Path

from app.policy_rag import build_policy_index


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--policies", type=Path, default=Path("data/policies"))
    parser.add_argument("--artifacts", type=Path, default=Path("policy_artifacts"))
    args = parser.parse_args()
    metadata = build_policy_index(args.policies, args.artifacts)
    print(f"Built {metadata['chunk_count']} chunks for {metadata['index_version']}.")


if __name__ == "__main__":
    main()
