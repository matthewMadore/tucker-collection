"""Tests for tucker_analytics.models.history_change."""

import dataclasses

import pytest

from tucker_analytics.models import HistoryChange


def test_a_change_is_a_frozen_pair_of_counts() -> None:
    change = HistoryChange(closed=1, opened=2)

    assert (change.closed, change.opened) == (1, 2)
    with pytest.raises(dataclasses.FrozenInstanceError):
        change.opened = 3  # type: ignore[misc]
