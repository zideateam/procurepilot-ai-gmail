"""Offline CLI for the Phase 16 immutable synthetic asset check."""

from pathlib import Path

from app.package_verifier import verify_model_package

if __name__ == "__main__":
    verified = verify_model_package(Path(__file__).resolve().parents[1])
    print(f"MODEL_PACKAGE_VERIFIED {len(verified)} assets")
