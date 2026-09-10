..  include:: /Includes.rst.txt

..  _important-93409-1789076914:

==============================================================
Important: #93409 - Consistent detection of URLs in plain text
==============================================================

See :issue:`93409`

Description
===========

URLs written as plain text - without an :html:`<a>` tag around them - are
detected in two places: the frontend turns them into links via
:typoscript:`parseFunc.makelinks`, and the reference index records them
through the :php:`url` soft reference parser, which is what EXT:linkvalidator
checks.

Both used different rules, so the same text could be rendered as a link in
the frontend while linkvalidator reported a different - and often broken -
URL for it. Text such as `(https://example.org/foo)` ended up in the
reference index as `https://example.org/foo)`, including the closing bracket.

Both now follow the same rules:

*   Trailing punctuation - `.`, `,`, `;`, `:`, `!`, `?` and quotation marks
    - is not part of an URL.
*   A closing bracket is only part of an URL if it has been opened within the
    URL itself. `https://example.org/TYPO3_(CMS)` therefore keeps its
    brackets, while the bracket of `(https://example.org/foo)` does not
    belong to the URL.
*   The frontend now also links URLs which are directly preceded by an
    opening bracket. Before, only URLs preceded by whitespace were linked.

Impact
======

Text such as `(https://example.org/foo)` is rendered as a link in the
frontend now, and URLs containing brackets are no longer cut off at their
last bracket.

Reference index entries of already saved records still contain the previously
detected URLs. They are updated as soon as a record is saved again, or by
running :guilabel:`Check and Update Reference Index` in the
:guilabel:`Maintenance` section of the Install Tool.

..  index:: Frontend, TypoScript, ext:linkvalidator
