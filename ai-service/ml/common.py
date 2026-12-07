"""Shared reproducible data and metric helpers for the Phase 07 classifier."""

from __future__ import annotations

import csv
import hashlib
import json
from collections.abc import Iterable
from pathlib import Path

from sklearn.metrics import accuracy_score, classification_report, confusion_matrix
from sklearn.model_selection import GroupShuffleSplit

CATEGORIES = [
    "IT Equipment",
    "Office Supplies",
    "Maintenance",
    "Facilities",
    "Travel",
    "Services",
]
REQUIRED_COLUMNS = {"text", "category", "language", "source_group", "split_group", "data_origin"}
RANDOM_SEED = 42


def load_dataset(path: Path) -> list[dict[str, str]]:
    with path.open("r", encoding="utf-8", newline="") as handle:
        rows = list(csv.DictReader(handle))
    if not rows or not REQUIRED_COLUMNS.issubset(rows[0]):
        raise ValueError("Dataset is empty or does not match the reviewed schema.")
    if any(row["category"] not in CATEGORIES for row in rows):
        raise ValueError("Dataset contains an unsupported category.")
    if any(not row["text"].strip() or not row["split_group"].strip() for row in rows):
        raise ValueError("Dataset contains empty text or split_group.")
    return rows


def dataset_fingerprint(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()


def holdout_split(rows: list[dict[str, str]]) -> tuple[list[int], list[int]]:
    groups = [row["split_group"] for row in rows]
    splitter = GroupShuffleSplit(n_splits=1, test_size=0.25, random_state=RANDOM_SEED)
    train, test = next(splitter.split(rows, groups=groups))
    train_groups = {groups[index] for index in train}
    test_groups = {groups[index] for index in test}
    if train_groups & test_groups:
        raise RuntimeError("Group leakage detected between training and held-out data.")
    return list(train), list(test)


def metric_report(actual: Iterable[str], predicted: Iterable[str]) -> dict[str, object]:
    actual_list = list(actual)
    predicted_list = list(predicted)
    report = classification_report(
        actual_list,
        predicted_list,
        labels=CATEGORIES,
        output_dict=True,
        zero_division=0,
    )
    matrix = confusion_matrix(actual_list, predicted_list, labels=CATEGORIES).tolist()
    return {
        "accuracy": accuracy_score(actual_list, predicted_list),
        "classification_report": report,
        "confusion_matrix": {"labels": CATEGORIES, "matrix": matrix},
    }


def write_json(path: Path, value: object) -> None:
    path.write_text(json.dumps(value, indent=2, sort_keys=True) + "\n", encoding="utf-8")
