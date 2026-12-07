"""Train the original grouped TF-IDF + Logistic Regression procurement model."""

from __future__ import annotations

import argparse
import hashlib
import platform
from pathlib import Path

import joblib
import sklearn
from sklearn.feature_extraction.text import TfidfVectorizer
from sklearn.linear_model import LogisticRegression
from sklearn.model_selection import GroupKFold, cross_val_score
from sklearn.pipeline import Pipeline

from ml.common import (
    CATEGORIES,
    RANDOM_SEED,
    dataset_fingerprint,
    holdout_split,
    load_dataset,
    metric_report,
    write_json,
)


def build_pipeline() -> Pipeline:
    return Pipeline(
        [
            ("tfidf", TfidfVectorizer(ngram_range=(1, 2), lowercase=True, strip_accents="unicode")),
            (
                "classifier",
                LogisticRegression(
                    max_iter=1000,
                    random_state=RANDOM_SEED,
                    class_weight="balanced",
                    solver="liblinear",
                ),
            ),
        ]
    )


def train(data_path: Path, artifact_dir: Path) -> dict[str, object]:
    rows = load_dataset(data_path)
    train_indices, test_indices = holdout_split(rows)
    texts = [row["text"] for row in rows]
    labels = [row["category"] for row in rows]
    groups = [row["split_group"] for row in rows]
    pipeline = build_pipeline()
    train_texts = [texts[index] for index in train_indices]
    train_labels = [labels[index] for index in train_indices]
    train_groups = [groups[index] for index in train_indices]
    cv = GroupKFold(n_splits=4)
    cv_scores = cross_val_score(
        pipeline,
        train_texts,
        train_labels,
        groups=train_groups,
        cv=cv,
        scoring="f1_macro",
    )
    pipeline.fit(train_texts, train_labels)
    test_texts = [texts[index] for index in test_indices]
    test_labels = [labels[index] for index in test_indices]
    metrics = metric_report(test_labels, pipeline.predict(test_texts))
    metrics["cross_validation"] = {
        "metric": "f1_macro",
        "scores": cv_scores.tolist(),
        "mean": float(cv_scores.mean()),
    }
    metrics["split"] = {
        "random_seed": RANDOM_SEED,
        "train_rows": len(train_indices),
        "held_out_rows": len(test_indices),
        "train_groups": sorted({groups[index] for index in train_indices}),
        "held_out_groups": sorted({groups[index] for index in test_indices}),
    }
    artifact_dir.mkdir(parents=True, exist_ok=True)
    model_path = artifact_dir / "procurement_category_model.joblib"
    joblib.dump(pipeline, model_path)
    model_hash = hashlib.sha256(model_path.read_bytes()).hexdigest()
    manifest = {
        "model_version": "phase07-synthetic-v1",
        "model_sha256": model_hash,
        "dataset_sha256": dataset_fingerprint(data_path),
        "dataset_rows": len(rows),
        "data_origin": "synthetic_demo_only",
        "categories": CATEGORIES,
        "pipeline": {
            "vectorizer": "TfidfVectorizer",
            "ngram_range": [1, 2],
            "classifier": "LogisticRegression",
            "solver": "liblinear",
            "random_seed": RANDOM_SEED,
        },
        "dependencies": {
            "python": platform.python_version(),
            "scikit_learn": sklearn.__version__,
            "joblib": joblib.__version__,
        },
    }
    write_json(artifact_dir / "manifest.json", manifest)
    write_json(artifact_dir / "evaluation.json", metrics)
    return {"manifest": manifest, "metrics": metrics}


def main() -> None:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument(
        "--data", type=Path, default=Path("data/procurement_categories_synthetic.csv")
    )
    parser.add_argument("--artifacts", type=Path, default=Path("artifacts"))
    args = parser.parse_args()
    result = train(args.data, args.artifacts)
    print(f"Saved model: {args.artifacts / 'procurement_category_model.joblib'}")
    print(f"Held-out accuracy: {result['metrics']['accuracy']:.4f}")
    print(
        "Warning: results use synthetic demonstration data only, not real-world business accuracy."
    )


if __name__ == "__main__":
    main()
