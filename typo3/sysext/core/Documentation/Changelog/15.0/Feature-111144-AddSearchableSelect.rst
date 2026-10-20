.. include:: /Includes.rst.txt

.. _feature-111144-1792402600:

==================================================================
Feature: #111144 - Search in dropdown menus and FormEngine selects
==================================================================

See :issue:`111144`

Description
===========

Editors can now search backend dropdown menus and single-selection fields
to find an option more quickly.

FormEngine single selects get the search automatically. Native single selects
elsewhere are made searchable by the new
:html:`<typo3-backend-searchable-select>` component. Dropdown menus get the
search from :js:`@typo3/backend/dropdown`, which already handles every
backend dropdown menu, when they opt in.

With seven or more visible options, the search field appears when the dropdown
opens. With fewer options, start typing to reveal the search field.

Search ignores case and accents. Matching text is highlighted, and the selected
option is marked with a checkmark.

A clear button resets the filter without changing the selection or activating
a dropdown action.

Use the arrow keys to navigate and Enter or a click to choose an option.
In a dropdown menu, Enter in the search field activates the first match once
a search term has been entered. Escape clears the search term. Without a
search term, Escape closes the list. Tab moves to the next control. Screen
readers announce the number of results. In a searchable select, they also
announce the option group when the active option moves into another group.

Arrow Up from the first dropdown result returns to the visible search field.
Pressing Arrow Up there keeps focus in search. Backspace from a dropdown entry
returns to search and deletes the last filter character. Navigating to the
first enabled result scrolls the list to the top to show group headings.
Active options scroll fully into view, accounting for the search field and
the available list height.

The option list of a searchable select grows to fit its longest option, so
entries do not wrap.

The styleguide's Select section demonstrates grouped selects, dropdown
menus, small option lists, preselection and disabled fields.

Dropdown menus
--------------

Dropdown menus get no search by default. Add
:html:`data-dropdown-search="true"` to a top-level menu rendered as a list of
:html:`.dropdown-item` entries to add the search, no matter whether it is
rendered by a Fluid template or JavaScript. For menus rendered by
:php:`DropDownButton`, call :php:`setSearchable(true)`. The markup of these
menus is not changed: the search field is added to the open menu only, and
the search highlights matches without changing the entries.

Entries with :html:`data-dropdown-search-always-visible` stay visible while
searching, for example the sort order below a list of sort fields:

.. code-block:: html

    <ul class="dropdown-menu" data-dropdown-search="true">
        <li><a class="dropdown-item" href="#">…</a></li>
        <li data-dropdown-search-always-visible>
            <a class="dropdown-item" href="#">Ascending</a>
        </li>
    </ul>

Menus that are not lists, such as toolbar items, and nested submenus are not
searchable.

Native selects
--------------

In a backend Fluid template, load the module with :html:`<f:asset.module>`
and wrap the native select as shown:

.. code-block:: html

    <f:asset.module
        identifier="@typo3/backend/element/searchable-select-element.js"
    />

    <label for="language" class="form-label">Language</label>
    <typo3-backend-searchable-select>
        <select id="language" name="language" class="form-select">
            <option value="de" selected>Deutsch</option>
            <option value="en">English</option>
            <option value="fr">Français</option>
        </select>
    </typo3-backend-searchable-select>

Keep the label, name, options and change handlers on the native select.
The native select retains form submission, validation, reset, icon updates
and onChange actions. The component updates that select and dispatches its
native :js:`input` and :js:`change` events when the user chooses a different
option. The label of the select names the control for screen readers.

FormEngine fields using :php:`selectSingle` or :php:`country` already include
the wrapper and load the module automatically. Set
:php:`'appearance' => ['searchable' => false]` in the field configuration to
keep the native select:

.. code-block:: php

    'config' => [
        'type' => 'select',
        'renderType' => 'selectSingle',
        'items' => [ /* … */ ],
        'appearance' => [
            'searchable' => false,
        ],
    ],

Impact
======

FormEngine fields rendered by :php:`SelectSingleElement` or
:php:`SelectCountryElement` are searchable when :php:`size` is unset or at
most :php:`1` and :php:`appearance.searchable` is not :php:`false`. Multiple
selects and listboxes with :php:`size > 1` remain native.

Other select controls and all dropdown menus are not changed unless they opt
in. The provider menu of the :guilabel:`System > Configuration` module opts
in. In an opted-in dropdown menu, the open menu contains an additional list
item holding the search field, and entries not matching the search term are
hidden. Typing on a menu entry moves focus into the search field, typing on
the trigger of a closed menu opens it and starts a search. With seven or more
entries, the search field receives focus when the menu opens. On mobile
devices, this is skipped on purpose: the software keyboard would cover most
of the screen and hide the menu entries. Users tap the search field to start
searching.

On mobile devices such as smartphones and tablets operated by touch without
hover support, native selects retain their usual selection interface.
Dropdown menus that opt in still provide search.

The seven-option threshold controls only the initial visibility of the search
field. Controls with fewer options reveal search on typing.

For enhanced native selects, the :html:`<typo3-backend-searchable-select>`
wrapper changes the DOM structure: JavaScript creates a separate visible
trigger button and option list. The original select is invisible but retained
for form values, events and the width of the control. Extensions using custom
CSS selectors, JavaScript DOM queries or markup assertions for FormEngine
single selects must review their integrations and adjust them where
necessary.

.. index:: Backend, JavaScript, TCA, ext:backend
