from pathlib import Path

import joblib

from ml.train import train


def test_training_is_grouped_reproducible_and_saves_a_loadable_model(tmp_path: Path) -> None:
    root = Path(__file__).resolve().parents[1]
    result = train(root / "data" / "procurement_categories_synthetic.csv", tmp_path)

    split = result["metrics"]["split"]
    assert set(split["train_groups"]).isdisjoint(split["held_out_groups"])
    assert result["manifest"]["data_origin"] == "synthetic_demo_only"
    assert len(result["manifest"]["categories"]) == 6
    model = joblib.load(tmp_path / "procurement_category_model.joblib")
    assert model.predict(["purchase network switch for office"])[0] == "IT Equipment"
