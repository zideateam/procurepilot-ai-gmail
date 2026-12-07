"""Measure reviewed fictional-policy retrieval questions."""

from __future__ import annotations

import argparse
import json
from pathlib import Path

from app.policy_rag import load_policy_index, search_policies


def main() -> None:
    parser = argparse.ArgumentParser()
    parser.add_argument("--artifacts", type=Path, default=Path("policy_artifacts"))
    parser.add_argument("--questions", type=Path, default=Path("data/policy_questions.json"))
    parser.add_argument("--output", type=Path, default=Path("policy_artifacts/evaluation.json"))
    args = parser.parse_args()
    index = load_policy_index(args.artifacts)
    questions = json.loads(args.questions.read_text(encoding="utf-8"))
    reciprocal_ranks: list[float] = []
    citations_correct = 0
    for item in questions:
        results = search_policies(index, item["question"], 1, {"policy.read"})
        ranks = [result["source_id"] for result in results]
        expected_source_id = item["expected_source_id"]
        rank = ranks.index(expected_source_id) + 1 if expected_source_id in ranks else None
        reciprocal_ranks.append(0.0 if rank is None else 1.0 / rank)
        citations_correct += int(rank is not None)
    report = {
        "question_count": len(questions),
        "recall_at_3": citations_correct / len(questions),
        "mrr_at_3": sum(reciprocal_ranks) / len(questions),
        "citation_correctness_at_3": citations_correct / len(questions),
    }
    args.output.write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    print(json.dumps(report, sort_keys=True))


if __name__ == "__main__":
    main()
