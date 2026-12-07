"""Run local inference using the saved Phase 07 classifier artifact."""

from __future__ import annotations

import argparse
import json
from pathlib import Path

import joblib


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--model", type=Path, default=Path("artifacts/procurement_category_model.joblib")
    )
    parser.add_argument("--text", required=True, help="Sanitized procurement description only.")
    args = parser.parse_args()
    pipeline = joblib.load(args.model)
    probabilities = pipeline.predict_proba([args.text])[0]
    labels = pipeline.classes_
    best = int(probabilities.argmax())
    print(
        json.dumps(
            {"category": str(labels[best]), "confidence": float(probabilities[best])},
            indent=2,
        )
    )


if __name__ == "__main__":
    main()
