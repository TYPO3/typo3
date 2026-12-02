..  include:: /Includes.rst.txt

..  _important-111757-1796747704:

==========================================================================
Important: #111757 - Query parameters keep their bytes when one is changed
==========================================================================

See :issue:`111757`

Description
===========

Several places in the TYPO3 Core took the address of a page, changed one
query parameter and built the query again from an array. That changed the
other parameters: `+` (a space) turned into `%2B` (a plus sign), a list
like `tag[]=1&tag[]=2` lost values, repeated names and names with a dot
such as `filter.color` did not survive. The workspace preview, for example,
linked back to a page that showed other content.

Two new methods of :php:`\TYPO3\CMS\Core\Utility\HttpUtility` change
the query of a PSR-7 URI and keep every other pair as it is written:

:php:`HttpUtility::withQueryParameter(UriInterface $uri, string $name, ?string $value)`
    Sets the parameter `$name` to `$value`, or removes it for `null`. The
    pairs that PHP reads into `$_GET` as `$name` or as an entry below it
    match: `columnsOnly` matches `columnsOnly[tt_content][0]=header` as
    well, `tx_news[id]` matches `tx_news[id]=1` and `tx_news[id][x]=2`, but
    not `tx_news[action]=show`. The first of them is replaced by
    `$name=$value` at its position, with name and value encoded, and the
    others are removed. If there is none, `$name=$value` is appended. A name
    with an empty index, such as `tag[]`, stands for a new entry of a list,
    as PHP reads it, so `$name=$value` is appended: `tag[]` and `1` added
    to `tag[]=5&tag[]=6` give `5, 6, 1`.

    A name is read as PHP reads it, and so is the name of each pair: `+` is
    a space, spaces before the name and everything from a NUL byte on are
    left out, and `.`, a space and a `[` without `]` in the top-level name
    are read as `_`, so `na.me` matches `na_me=1`. An index is compared as
    it is written: `tag[]` matches `tag[]=1`, but not `tag[0]=1`. Empty
    pairs stay. An unchanged URI is returned as it is.

:php:`HttpUtility::withoutQueryParameters(UriInterface $uri, string ...$names)`
    Removes the parameters, as :php:`withQueryParameter()` does for `null`.

:php:`withQueryParameter()` throws an :php:`\InvalidArgumentException` for
a value and a name that PHP does not read, such as an empty one or `[a]`;
such a name removes nothing. Both return a URI of the class they were
given.

..  code-block:: php

    use TYPO3\CMS\Core\Http\Uri;
    use TYPO3\CMS\Core\Utility\HttpUtility;

    $uri = new Uri('https://example.org/search?q=a+b&tag[]=1&tag[]=2&token=abc');

    HttpUtility::withQueryParameter($uri, 'page', '2');
    // https://example.org/search?q=a+b&tag%5B%5D=1&tag%5B%5D=2&token=abc&page=2

    HttpUtility::withoutQueryParameters($uri, 'tag', 'token');
    // https://example.org/search?q=a+b

    HttpUtility::withQueryParameter(new Uri('/?tx_news[id]=1&tx_news[action]=show'), 'tx_news[id]', '3');
    // /?tx_news%5Bid%5D=3&tx_news%5Baction%5D=show

The Core uses these methods for the links of the workspace preview, the CSP
reports and the reporting URL, the referrer refresh, the redirect without a
needless `cHash` and the button "Edit whole record", whose link no longer
carries an empty `columnsOnly` but no `columnsOnly` at all.

Changes that can be noticed
---------------------------

*   The redirect without a needless `cHash` (308) removes `cHash` from the
    query of the request and keeps every other pair as it is written.
    Before, it wrote the arguments of the page as PHP reads them, sorted by
    name and route arguments first: a name that came twice once with its
    last value, a space as `%20`, a list with explicit keys
    (`tag%5B0%5D=1`) and a dot in a name as `_`. It no longer repeats a
    route argument of the path that the `cHash` excludes in the query,
    which made the next request a 404. If PHP reads a `cHash` from a pair
    that is not separated by `&`, such as `id=1;cHash=…` with
    `arg_separator.input` `&;`, there is no redirect, as it would lead to
    the same address again.

*   A redirect of EXT:redirects with additional parameters passes `+` and
    lists on as configured. To a page, the additional parameters are read
    as PHP reads them and merged key by key with the parameters of the
    request, if "Keep query parameters" is set. A list is merged by index:
    `tag[]=1` with `tag` = `5, 6` in the request gives `1, 6`, where it gave
    `5, 6, 1` before. To a target given as a URL, such as an external
    address, a file, a folder or a path, the query of the request, if "Keep
    query parameters" is set, is no longer parsed and built again: its
    pairs stay as they are written. The pairs of the additional parameters
    and then of the query of the target are set on it one after the other
    with :php:`HttpUtility::withQueryParameter()`, so their names and values
    are encoded again, a space as `%20`. The additional parameters replace
    those of the request, and the query of the target replaces both, as
    before, so every application reads the same value. A replaced parameter
    keeps its position: `tx_news[id]=3` replaces `tx_news[id]=1` and keeps
    `tx_news[action]=show`, and `tag[0]=1` replaces `tag[0]=5` before
    `tag[1]=6`. A pair with an empty index adds an entry to a list, as PHP
    reads it, and replaces nothing: `tag[]=1` in the query of the target
    and `tag[]=5&tag[]=6` in the request give `5, 6, 1`, where PHP merged
    them by index to `1, 6` before. A pair whose name PHP does not read,
    such as `[a]=1`, is appended as it is written. A redirect to a record
    is unchanged.

*   A CSP report keeps the query of an address as the browser sent it,
    only encoded as a URI. A new report whose blocked address has repeated
    names, names with a dot or without a value, `+`, lists written with
    `[]` or encoded characters such as `%7e` can get another summary than
    older reports for the same address, so the backend module "Content
    Security Policy" shows it apart from them.

*   A log channel that an extension configures for the syslog button of
    EXT:dashboard is encoded as RFC 3986 says: a space as `%20` instead of
    `+`, `~` as it is. PHP reads the same values.

..  index:: PHP-API, Frontend, Backend, ext:core, ext:redirects
