"""Display saved Phase 07 held-out metrics without retraining or inventing scores."""

from __future__ import annotations

import argparse
import json
from pathlib import Path


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--artifacts", type=Path, default=Path("artifacts"))
    args = parser.parse_args()
    evaluation_path = args.artifacts / "evaluation.json"
    if not evaluation_path.exists():
        raise SystemExit("No evaluation artifact found. Run ml.train first.")
    metrics = json.loads(evaluation_path.read_text(encoding="utf-8"))
    print(json.dumps(metrics, indent=2, sort_keys=True))
    print("Warning: these are synthetic demonstration metrics, not real-world business accuracy.")


if __name__ == "__main__":
    main()
