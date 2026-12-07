"""Fetch the pinned MiniLM snapshot during an approved image build only."""

from app.policy_rag import load_embedding_model

if __name__ == "__main__":
    load_embedding_model(allow_download=True)
