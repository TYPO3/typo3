..  include:: /Includes.rst.txt
..  _concepts-finishers-redirectfinisher:
..  _finishers-redirect:

=================
Redirect finisher
=================

This finisher redirects the user to a particular page after the form has been submitted.
Parameters can be added to the URL.

..  contents:: Table of contents

..  important::

    Finishers are executed in the order defined in your form definition.
    This finisher stops the execution of all subsequent finishers in order to perform
    the redirect. Therefore, this finisher should always be the last finisher to be
    executed. Finishers placed after this one in the form definition will be ignored.

..  _apireference-finisheroptions-redirectfinisher-options:

Redirect finisher options
=========================

..  _apireference-finisheroptions-redirectfinisher-options-pageuid:

..  confval:: Page: [pageUid]
    :name: redirectfinisher-pageUid
    :type: int
    :required: true
    :default: `1`

    ID of the page to redirect to. Button :guilabel:`Page` can be used to select
    a page from the page tree.

..  _apireference-finisheroptions-redirectfinisher-options-additionalparameters:

..  confval:: Additional parameters: [additionalParameters]
    :name: redirectfinisher-additionalParameters
    :type: string
    :required: false
    :default: `''`

    URL parameters which will be appended to the URL.

..  _apireference-finisheroptions-redirectfinisher-options-fragment:

..  confval:: URL fragment: [fragment]
    :name: redirectfinisher-fragment
    :type: string
    :required: false
    :default: `''`

    The uid of a content element or a custom fragment identifier, which is
    appended to the URL and used as section anchor.

    Adds a fragment (e.g. :html:`#foo`) to the redirect link. The :html:`#`
    character can be omitted. For the uid of a content element, the fragment
    of its record link is used, configured with TypoScript
    :typoscript:`config.recordLinks.content`: :html:`#c9` with the default
    configuration. No fragment is added if the content element
    cannot be linked, for example because it is hidden.

..  _apireference-finisheroptions-redirectfinisher-options-additional:

Additional redirect finisher options
====================================

These options can be set in the form definition YAML or
programmatically in the options array. They cannot be set in the backend form editor:

..  _apireference-finisheroptions-redirectfinisher-options-delay:

..  confval:: delay
    :name: redirectfinisher-delay
    :type: int
    :required: false
    :default: `0`

    The redirect delay in seconds.

..  _apireference-finisheroptions-redirectfinisher-options-statuscode:

..  confval:: statusCode
    :name: redirectfinisher-statusCode
    :type: int
    :required: false
    :default: `303`

    The HTTP status code for the redirect. Default is "303 See Other".

..  confval:: translation.propertiesExcludedFromTranslation
    :name: redirectfinisher-translation-propertiesExcludedFromTranslation
    :type: array
    :default: `[]`

    Defines a list of finisher option properties to be excluded from
    translation.

    If set, these properties are not processed by the
    :php-short:`\TYPO3\CMS\Form\Service\TranslationService` during translation.
    This prevents their values from being replaced by
    translated equivalents, even if translations exist for those options.

    This option is usually generated automatically shen FlexForm overrides
    are in place and normally does not need to be set manually in the form
    definition.

    See `Skip translation of overridden form finisher options <https://docs.typo3.org/permalink/typo3/cms-form:concepts-finishers-confirmationfinisher-yaml-propertiesexcludedfromtranslation>`_
    for an example.

..  _concepts-finishers-redirectfinisher-yaml:

Redirect finisher in a YAML form definition
===========================================

..  literalinclude:: _codesnippets/_form.yaml
    :caption: public/fileadmin/forms/my_form.yaml

..  _concepts-finishers-redirectfinisher-last:

Example: Load the redirect finisher last
========================================

..  literalinclude:: _codesnippets/_example-redirect.yaml
    :caption: public/fileadmin/forms/my_form_with_multiple_finishers.yaml

..  _apireference-finisheroptions-redirectfinisher:

Using a Redirect finisher in PHP code
=====================================

Developers can use the finisher key `Redirect` to create redirect finishers in their own classes:

..  literalinclude:: _codesnippets/_finisher.php.inc
    :language: php

This finisher is implemented in :php:`TYPO3\CMS\Form\Domain\Finishers\RedirectFinisher`.
