"""Keeps the README examples in step with examples/usage.py, which mypy type-checks."""

from __future__ import annotations

import re
from pathlib import Path

import pytest

ROOT = Path(__file__).resolve().parent.parent
BLOCK = re.compile(r"^```python\n(.*?)^```", re.MULTILINE | re.DOTALL)


def normalize(code: str) -> str:
    return "\n".join(line.strip() for line in code.splitlines() if line.strip())


README_BLOCKS = BLOCK.findall((ROOT / "README.md").read_text(encoding="utf-8"))


def test_the_readme_has_python_examples() -> None:
    assert len(README_BLOCKS) >= 10


@pytest.mark.parametrize("block", README_BLOCKS)
def test_every_readme_example_is_type_checked(block: str) -> None:
    examples = normalize((ROOT / "examples" / "usage.py").read_text(encoding="utf-8"))

    assert normalize(block) in examples
