#!/usr/bin/env python3
"""Regenerate assets/colors-celos.css from WordPress's "Default" (modern) admin scheme.

Usage: python3 tools/build-colors.py /path/to/wordpress/wp-admin/css/colors/modern/colors.css

Swaps the scheme's blues and greys for CELOS greens, then appends the
--wp-admin-theme-color variables the block editor reads. Run it after a major
WordPress update changes the admin styles, then look over the admin.
"""
import os
import sys

SWAPS = [
    ("rgb(101.9230769231, 126.5384615385, 238.0769230769)", "#6f9a6f"),  # lighter accent
    ("rgb(23.6923076923, 58.1538461538, 214.3076923077)", "#2c4f2c"),  # darker-20
    ("rgb(50.4, 79.2, 209.7)", "#3a643a"),
    ("rgb(33.0384615385, 68.7307692308, 230.4615384615)", "#365f36"),  # darker-10
    ("rgb(12.15, 12.15, 12.15)", "#16261a"),  # menu, darker
    ("rgb(47.85, 47.85, 47.85)", "#2e4834"),  # menu, lighter
    ("rgb(187.5, 187.5, 187.5)", "#c4d6c2"),  # muted text on the menu
    ("#3858e9", "#3f6e3f"),  # primary
    ("#7b90ff", "#b5dbb0"),  # highlight on dark
    ("#1e1e1e", "#1f3324"),  # menu background
    ("#949494", "#a9bfa7"),  # menu icons
]

HEADER = """/*!
 * CELOS green admin colour scheme (CELOS Admin plugin).
 * Generated from WordPress's own "Default" (modern) scheme with the CELOS
 * greens swapped in; regenerate with tools/build-colors.py after major
 * WordPress updates.
 */"""

VARIABLES = """
/* Theme colour for the block editor and other React screens. */
body.admin-color-celos {
  --wp-admin-theme-color: #3f6e3f;
  --wp-admin-theme-color--rgb: 63, 110, 63;
  --wp-admin-theme-color-darker-10: #365f36;
  --wp-admin-theme-color-darker-10--rgb: 54, 95, 54;
  --wp-admin-theme-color-darker-20: #2c4f2c;
  --wp-admin-theme-color-darker-20--rgb: 44, 79, 44;
  --wp-admin-border-width-focus: 2px;
}
@media (min-resolution: 192dpi) {
  body.admin-color-celos { --wp-admin-border-width-focus: 1.5px; }
}

/*
 * WordPress 7's editor sets its colours inline from a fixed list of the core
 * schemes and falls back to blue for any other, so restate them here.
 */
html:has(> body.admin-color-celos),
body.admin-color-celos [class$="__root"] {
  --wp-admin-theme-color: #3f6e3f !important;
  --wp-admin-theme-color--rgb: 63, 110, 63 !important;
  --wp-admin-theme-color-darker-10: #365f36 !important;
  --wp-admin-theme-color-darker-10--rgb: 54, 95, 54 !important;
  --wp-admin-theme-color-darker-20: #2c4f2c !important;
  --wp-admin-theme-color-darker-20--rgb: 44, 79, 44 !important;
  --wpds-color-background-interactive-brand-strong: #3f6e3f !important;
  --wpds-color-background-interactive-brand-strong-active: #2c4f2c !important;
  --wpds-color-background-interactive-brand-weak-active: #e3efe3 !important;
  --wpds-color-foreground-interactive-brand: #3f6e3f !important;
  --wpds-color-foreground-interactive-brand-active: #1f3a1f !important;
  --wpds-color-foreground-interactive-brand-strong: #ffffff !important;
  --wpds-color-foreground-interactive-brand-strong-active: #ffffff !important;
  --wpds-color-background-thumb-brand: #3f6e3f !important;
  --wpds-color-background-thumb-brand-active: #3f6e3f !important;
  --wpds-color-stroke-focus: #3f6e3f !important;
  --wpds-color-stroke-interactive-brand: #3f6e3f !important;
  --wpds-color-stroke-interactive-brand-active: #2c4f2c !important;
  --wpds-color-stroke-surface-brand: #b9cfb9 !important;
  --wpds-color-stroke-surface-brand-strong: #3f6e3f !important;
  --wpds-color-background-surface-brand: #eef6ee !important;
}
"""


def main():
    if len(sys.argv) != 2:
        sys.exit(__doc__)
    with open(sys.argv[1], encoding="utf-8") as f:
        css = f.read()
    for old, new in SWAPS:
        css = css.replace(old, new)
    css = css.replace("/*! This file is auto-generated */", HEADER, 1) + VARIABLES
    out = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "assets", "colors-celos.css")
    with open(out, "w", encoding="utf-8") as f:
        f.write(css)
    print("wrote", out)


if __name__ == "__main__":
    main()
