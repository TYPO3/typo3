:navigation-title: Form elements

..  include:: /Includes.rst.txt
..  _concepts-formelements:

=============
Form elements
=============

Form definitions (:file:`.form.yaml`) use form elements to render
frontend forms. These elements define input fields, layout containers,
multi-step pages, and static content.

This chapter explains how form elements are structured in the element tree.
It lists common configuration options and details all built-in element types.

..  card-grid::
    :columns: 1
    :columns-md: 2
    :gap: 4
    :class: pb-4
    :card-height: 100

    ..  card:: :ref:`Architecture <concepts-formelements-hierarchy>`

        Core concepts:
        :ref:`Renderables hierarchy <concepts-formelements-hierarchy>`,
        :ref:`Common element properties
        <concepts-formelements-common-properties>`,
        and :ref:`Custom Fluid properties <concepts-formelements-properties>`.

    ..  card:: :ref:`Structural elements <concepts-formelements-structural>`

        Multi-step pages and summary screens: :ref:`Page <formelements-page>`
        and :ref:`SummaryPage <formelements-summarypage>`.

    ..  card:: :ref:`Container elements <concepts-formelements-containers>`

        Group fields with :ref:`Fieldset <formelements-fieldset>` or arrange
        responsive 12-column layouts with :ref:`GridRow <formelements-gridrow>`.

    ..  card:: :ref:`Text and input elements <concepts-formelements-text>`

        Single-line and multi-line text controls:
        :ref:`Text <formelements-text>`,
        :ref:`Textarea <formelements-textarea>`,
        :ref:`Password <formelements-password>`, and
        :ref:`AdvancedPassword <formelements-advancedpassword>`.

    ..  card:: :ref:`HTML5 input elements <concepts-formelements-html5>`

        Browser-native inputs for dates, email addresses, numbers, and URLs.

    ..  card:: :ref:`Selection elements <concepts-formelements-selection>`

        Select dropdowns, single checkboxes, checkbox groups, and radio buttons.

    ..  card:: :ref:`File and media uploads <concepts-formelements-uploads>`

        File and image uploads handled through the File Abstraction Layer (FAL).

    ..  card:: :ref:`Presentation elements <concepts-formelements-special>`

        Static text, embedded content elements, hidden inputs, and honeypot spam
        protection.


..  _concepts-formelements-hierarchy:

The renderables hierarchy
=========================

Form definitions organize elements in a tree structure under the
:yaml:`renderables` key. The form framework traverses this hierarchy from the
root form down to individual fields.

..  _concepts-formelements-hierarchy-form:

Top-level form container
------------------------

The root element of a form definition is always of type :yaml:`Form`. It holds
form metadata including identifier, prototype, finishers, and the top-level
:yaml:`renderables` list:

..  code-block:: yaml

    identifier: contact-form
    label: 'Contact form'
    prototype: standard
    type: Form
    renderables:
      -
        identifier: page-1
        label: 'Step 1: Contact details'
        type: Page
        renderables:
          # Form elements reside here

..  important::
    The top-level :yaml:`renderables` list must contain only :yaml:`Page` or
    :yaml:`SummaryPage` elements. Placing input fields or containers directly
    under :yaml:`Form` throws an exception. Every form requires at least one
    page.

..  _concepts-formelements-hierarchy-page:

Page elements
-------------

Page elements (:yaml:`Page` and :yaml:`SummaryPage`) structure a form into one
or more steps:

*   **No nesting:** Page elements cannot be nested inside each other.
*   **Single-step forms:** Use a single :yaml:`Page` element.
*   **Multi-step forms:** Define two or more :yaml:`Page` elements. Navigation
    buttons between steps can be configured per page via
    :yaml:`renderingOptions`.

..  _concepts-formelements-hierarchy-containers:

Container elements
------------------

Container elements such as :yaml:`Fieldset` and :yaml:`GridRow` group fields
semantically or visually inside a page. Containers can hold other form elements
in their own nested :yaml:`renderables` list.

..  _concepts-formelements-hierarchy-tree-overview:

Structural tree overview
------------------------

..  code-block:: yaml
    :caption: Complete form structure with page, fieldset, and grid layout

    identifier: registration-form
    label: 'Registration form'
    prototype: standard
    type: Form
    renderables:
      -
        identifier: step-account
        label: 'Account details'
        type: Page
        renderables:
          -
            identifier: personal-details
            label: 'Personal information'
            type: Fieldset
            renderables:
              -
                identifier: grid-name
                type: GridRow
                renderables:
                  -
                    identifier: first-name
                    label: 'First name'
                    type: Text
                  -
                    identifier: last-name
                    label: 'Last name'
                    type: Text
          -
            identifier: email
            label: 'Email address'
            type: Email


..  _concepts-formelements-common-properties:

Common element properties
=========================

Most form elements share standard configuration keys. They define identifiers,
labels, CSS classes, and HTML attributes. In addition, they configure
validators and variants.

..  _concepts-formelements-common-configuration-keys:

Top-level configuration keys
----------------------------

..  _formelements-common-identifier:

..  confval:: identifier
    :name: formelement-common-identifier
    :type: string
    :required: true

    The technical identifier of the form element. It must be unique within
    the form definition.

    The identifier is used to:

    *   Set the HTML input field name (for example,
        :html:`name="tx_form_formframework[<form identifier>][<identifier>]"`).
    *   Reference submitted values in finishers via :yaml:`{<identifier>}`
        (such as in :yaml:`EmailToReceiverFinisher` or
        :yaml:`SaveToDatabaseFinisher`).
    *   Map validation errors back to the field.
    *   Reference field values in conditional variant expressions (for example,
        :yaml:`condition: 'traverse(formValues, "<identifier>") == "yes"'`).
    *   Translate labels in XLF files via
        :yaml:`element.<identifier>.properties.label` (see
        :ref:`translating a form definition
        <concepts-frontendrendering-translation-formdefinition>`).

..  _formelements-common-type:

..  confval:: type
    :name: formelement-common-type
    :type: string
    :required: true

    The element type name registered in the prototype configuration (for
    example :yaml:`Text`, :yaml:`RadioButton`, or :yaml:`FileUpload`).

..  _formelements-common-label:

..  confval:: label
    :name: formelement-common-label
    :type: string
    :default: `''`

    The label rendered for the form element, typically inside a :html:`<label>`
    tag. It can be translated via XLF files (see
    :ref:`translating a form definition
    <concepts-frontendrendering-translation-formdefinition>`).

..  _formelements-common-defaultvalue:

..  confval:: defaultValue
    :name: formelement-common-defaultvalue
    :type: mixed
    :default: `''`

    The initial value when the form is rendered for the first time. For
    selection elements like :yaml:`SingleSelect` or :yaml:`RadioButton`, this
    matches the key of the selected option.

..  _formelements-common-renderingoptions-enabled:

..  confval:: renderingOptions.enabled
    :name: formelement-common-renderingoptions-enabled
    :type: bool
    :default: `true`

    Controls whether the element is rendered. When set to :yaml:`false`, the
    element is omitted from the HTML output and excluded from validation. This
    is often toggled dynamically using conditional variants.

..  _concepts-formelements-common-properties-dictionary:

Common properties
-----------------

The :yaml:`properties` key configures help texts, CSS classes, and HTML
attributes. Default CSS classes are defined in the prototype configuration of
each element type and can be overridden in the form definition:

..  _formelements-common-properties-elementdescription:

..  confval:: properties.elementDescription
    :name: formelement-common-properties-elementdescription
    :type: string
    :default: `''`

    Help text rendered below the form field. The form framework automatically
    connects the description to the input field using
    :html:`aria-describedby="{element.uniqueIdentifier}-desc"`.

..  _formelements-common-properties-containerclassattribute:

..  confval:: properties.containerClassAttribute
    :name: formelement-common-properties-containerclassattribute
    :type: string

    CSS class applied to the wrapper container around the form element (for
    example, :html:`form-element form-element-text mb-3`).

..  _formelements-common-properties-elementclassattribute:

..  confval:: properties.elementClassAttribute
    :name: formelement-common-properties-elementclassattribute
    :type: string

    CSS class applied directly to the form control tag (for example,
    :html:`form-control` on text inputs or :html:`form-check-input` on
    checkboxes).

..  _formelements-common-properties-elementerrorclassattribute:

..  confval:: properties.elementErrorClassAttribute
    :name: formelement-common-properties-elementerrorclassattribute
    :type: string

    CSS class added to the form control when validation fails for this field
    (for example, :html:`is-invalid`).

..  _formelements-common-properties-labelclassattribute:

..  confval:: properties.labelClassAttribute
    :name: formelement-common-properties-labelclassattribute
    :type: string

    CSS class applied to the :html:`<label>` tag (for example,
    :html:`form-label` or :html:`form-check-label`).

..  _formelements-common-properties-fluidadditionalattributes:

..  confval:: properties.fluidAdditionalAttributes
    :name: formelement-common-properties-fluidadditionalattributes
    :type: array
    :default: `[]`

    Additional HTML attributes passed directly to the form control tag
    (:html:`<input>`, :html:`<select>`, or :html:`<textarea>`).

    Common attributes include autocomplete settings and validation limits
    (:html:`min`, :html:`max`). You can also pass accessibility
    (:html:`aria-*`) and data attributes (:html:`data-*`).

    ..  code-block:: yaml

        renderables:
          -
            identifier: contact-name
            label: 'Contact name'
            type: Text
            properties:
              fluidAdditionalAttributes:
                autocomplete: 'name'
                data-tracking: 'contact-name'

..  _concepts-formelements-common-validators-variants:

Validators and variants
-----------------------

..  _formelements-common-validators:

..  confval:: validators
    :name: formelement-common-validators
    :type: array
    :default: `[]`

    Validators executed when the form is submitted. Each entry specifies an
    :yaml:`identifier` matching a registered validator prototype and optional
    configuration :yaml:`options`.

    For a list of all built-in validators, see the
    :ref:`validators chapter <concepts-validators>`.

    ..  code-block:: yaml

        renderables:
          -
            identifier: user-code
            label: 'Access code'
            type: Text
            validators:
              -
                identifier: NotEmpty
              -
                identifier: StringLength
                options:
                  minimum: 5
                  maximum: 100

..  _formelements-common-variants:

..  confval:: variants
    :name: formelement-common-variants
    :type: array
    :default: `[]`

    Conditional rules to alter element properties, validators, or
    :yaml:`renderingOptions` at runtime using Symfony expressions.

    For details on conditional rules and expression syntax, see the
    :ref:`variants chapter <concepts-variants>`.

    ..  code-block:: yaml

        renderables:
          -
            identifier: subscribe-newsletter
            label: 'Subscribe to newsletter'
            type: Checkbox
          -
            identifier: newsletter-topics
            label: 'Newsletter topics'
            type: MultiCheckbox
            renderingOptions:
              enabled: false
            variants:
              -
                identifier: show-when-subscribed
                condition: 'traverse(formValues, "subscribe-newsletter") == 1'
                renderingOptions:
                  enabled: true


..  _concepts-formelements-properties:

Custom properties in Fluid templates
====================================

You can define custom keys inside :yaml:`properties`. They are accessible in
the element's Fluid template via :fluid:`{element.properties.<key>}`:

..  code-block:: yaml

    renderables:
      -
        identifier: custom-field
        label: 'Custom field'
        type: Text
        properties:
          highlightNotice: 'Special conditions apply'

In a custom Fluid template:

..  code-block:: html

    <f:if condition="{element.properties.highlightNotice}">
        <div class="alert alert-info">
            {element.properties.highlightNotice}
        </div>
    </f:if>

For multilingual forms, custom properties can also be translated via the
translation ViewHelper (see
:ref:`translating a form definition
<concepts-frontendrendering-translation-formdefinition>`):

..  code-block:: html

    {formvh:translateElementProperty(element: element, property: 'highlightNotice')}


..  _concepts-formelements-reference:

Built-in form elements reference
================================

The form framework provides the following built-in form elements:


..  _concepts-formelements-structural:

Structural elements
-------------------

Structural elements define pages and multi-step workflows.

..  _formelements-page:

Page
~~~~

Each `Page` forms a separate step in the form workflow. Every form definition
requires at least one `Page`. In multi-step forms, TYPO3 preserves submitted
values across requests in the form runtime state until the final page finishes.
Finishers execute only after the user submits the final page.

`Page` elements must reside directly at the top level of the form's
:yaml:`renderables` collection. Nesting a `Page` inside another container
throws an exception.

..  _formelements-page-renderingoptions-previousbuttonlabel:

..  confval:: renderingOptions.previousButtonLabel
    :name: formelement-page-renderingoptions-previousbuttonlabel
    :type: string
    :default: `'previous Page'`

    Label text displayed on the previous step navigation button.

..  _formelements-page-renderingoptions-nextbuttonlabel:

..  confval:: renderingOptions.nextButtonLabel
    :name: formelement-page-renderingoptions-nextbuttonlabel
    :type: string
    :default: `'next Page'`

    Label text displayed on the next step navigation button.

..  code-block:: yaml

    renderables:
      -
        identifier: page-contact
        label: 'Contact information'
        type: Page
        renderingOptions:
          previousButtonLabel: 'Previous step'
          nextButtonLabel: 'Proceed to step 2'
        renderables:
          -
            identifier: full-name
            label: 'Full name'
            type: Text

*   Setup reference: :ref:`Page
    <prototypes.prototypeIdentifier.formelementsdefinition.page>`

..  _formelements-summarypage:

SummaryPage
~~~~~~~~~~~

Display a read-only overview of all submitted values with `SummaryPage`.
Placed as the final form step, submitting this page completes the workflow
and executes the configured finishers.

..  _formelements-summarypage-renderingoptions-previousbuttonlabel:

..  confval:: renderingOptions.previousButtonLabel
    :name: formelement-summarypage-renderingoptions-previousbuttonlabel
    :type: string
    :default: `'previous Page'`

    Label text displayed on the button that returns to the previous step.

..  _formelements-summarypage-renderingoptions-nextbuttonlabel:

..  confval:: renderingOptions.nextButtonLabel
    :name: formelement-summarypage-renderingoptions-nextbuttonlabel
    :type: string
    :default: `'next Page'`

    Label text displayed on the final submit button.

..  code-block:: yaml

    renderables:
      -
        identifier: page-summary
        label: 'Summary and confirmation'
        type: SummaryPage
        renderingOptions:
          previousButtonLabel: 'Edit previous steps'
          nextButtonLabel: 'Submit application'

*   Setup reference: :ref:`SummaryPage
    <prototypes.prototypeIdentifier.formelementsdefinition.summarysummarypage>`


..  _concepts-formelements-containers:

Container elements
------------------

Container elements group other elements semantically or arrange them in
multi-column layouts.

..  _formelements-fieldset:

Fieldset
~~~~~~~~

Group related input fields visually and structurally with `Fieldset`. The
container wraps nested child elements in an HTML :html:`<fieldset>` tag with
an optional :html:`<legend>`.

..  code-block:: yaml

    renderables:
      -
        identifier: billing-address
        label: 'Billing address'
        type: Fieldset
        renderables:
          -
            identifier: street
            label: 'Street and number'
            type: Text
          -
            identifier: city
            label: 'City'
            type: Text

*   Setup reference: :ref:`Fieldset
    <prototypes.prototypeIdentifier.formelementsdefinition.fieldset>`

..  _formelements-gridrow:

GridRow
~~~~~~~

Arrange form controls horizontally across a responsive 12-column grid with
`GridRow`. Child elements specify their column widths per viewport inside
:yaml:`properties.gridColumnClassAutoConfiguration`.

..  _formelements-gridrow-properties-gridcolumnclassautoconfiguration:

..  confval:: properties.gridColumnClassAutoConfiguration
    :name: formelement-gridrow-properties-gridcolumnclassautoconfiguration
    :type: array

    Configures responsive column wrapping for child elements placed within a
    `GridRow`.

    In `GridRow.yaml`, the grid defaults to a 12-column system (`gridSize: 12`).
    It supports six responsive viewports from `xs` and `sm` up to `xxl`.

    Child elements placed within a `GridRow` specify how many columns they
    consume per viewport by declaring:

    ..  code-block:: yaml

        renderables:
          -
            identifier: first-name
            label: 'First name'
            type: Text
            properties:
              gridColumnClassAutoConfiguration:
                viewPorts:
                  xs:
                    numbersOfColumnsToUse: 12
                  md:
                    numbersOfColumnsToUse: 6

..  code-block:: yaml

    renderables:
      -
        identifier: row-name
        label: 'Name row'
        type: GridRow
        renderables:
          -
            identifier: first-name
            label: 'First name'
            type: Text
            properties:
              gridColumnClassAutoConfiguration:
                viewPorts:
                  xs:
                    numbersOfColumnsToUse: 12
                  md:
                    numbersOfColumnsToUse: 6
          -
            identifier: last-name
            label: 'Last name'
            type: Text
            properties:
              gridColumnClassAutoConfiguration:
                viewPorts:
                  xs:
                    numbersOfColumnsToUse: 12
                  md:
                    numbersOfColumnsToUse: 6

*   Setup reference: :ref:`GridRow
    <prototypes.prototypeIdentifier.formelementsdefinition.gridrow>`


..  _concepts-formelements-text:

Text and input elements
-----------------------

Text elements capture user input as strings. They range from simple
single-line inputs to multi-line textareas and masked password fields.

..  _formelements-text:

Text
~~~~

`Text` provides a single-line :html:`<input type="text">` field.

..  code-block:: yaml

    renderables:
      -
        identifier: organization
        label: 'Company name'
        type: Text
        properties:
          elementDescription: 'Enter the registered company name.'
        validators:
          -
            identifier: NotEmpty

*   Setup reference: :ref:`Text
    <prototypes.prototypeIdentifier.formelementsdefinition.text>`

..  _formelements-textarea:

Textarea
~~~~~~~~

Multi-line text input is handled by `Textarea`, creating an HTML
:html:`<textarea>` element for longer text or comments.

..  code-block:: yaml

    renderables:
      -
        identifier: message
        label: 'Your message'
        type: Textarea
        properties:
          elementDescription: 'Please enter up to 1000 characters.'
          fluidAdditionalAttributes:
            rows: '6'
            cols: '40'
        validators:
          -
            identifier: StringLength
            options:
              maximum: 1000

*   Setup reference: :ref:`Textarea
    <prototypes.prototypeIdentifier.formelementsdefinition.textareaarea>`

..  _formelements-password:

Password
~~~~~~~~

`Password` renders a masked :html:`<input type="password">` field.

..  code-block:: yaml

    renderables:
      -
        identifier: account-password
        label: 'Password'
        type: Password
        properties:
          fluidAdditionalAttributes:
            autocomplete: 'new-password'
        validators:
          -
            identifier: NotEmpty
          -
            identifier: StringLength
            options:
              minimum: 12

*   Setup reference: :ref:`Password
    <prototypes.prototypeIdentifier.formelementsdefinition.password>`

..  _formelements-advancedpassword:

AdvancedPassword
~~~~~~~~~~~~~~~~

Registration workflows requiring confirmation use `AdvancedPassword` to render
both a main password field and a repeat field. TYPO3 automatically compares
both submitted values and rejects mismatches without requiring an extra
validator.

..  _formelements-advancedpassword-properties-confirmationlabel:

..  confval:: properties.confirmationLabel
    :name: formelement-advancedpassword-properties-confirmationlabel
    :type: string
    :default: `''`

    Label displayed for the password confirmation input field.

..  _formelements-advancedpassword-properties-confirmationclassattribute:

..  confval:: properties.confirmationClassAttribute
    :name: formelement-advancedpassword-properties-confirmationclassattribute
    :type: string
    :default: `'form-control'`

    CSS class applied directly to the password confirmation `<input>` tag.

..  _formelements-advancedpassword-properties-renderfieldset:

..  confval:: properties.renderFieldset
    :name: formelement-advancedpassword-properties-renderfieldset
    :type: bool
    :default: `true`

    Whether to wrap the two password fields inside an HTML `<fieldset>`.

..  code-block:: yaml

    renderables:
      -
        identifier: user-password
        label: 'Choose password'
        type: AdvancedPassword
        properties:
          confirmationLabel: 'Repeat password'
          confirmationClassAttribute: 'form-control'
          fluidAdditionalAttributes:
            autocomplete: 'new-password'
        validators:
          -
            identifier: NotEmpty
          -
            identifier: StringLength
            options:
              minimum: 12

*   Setup reference: :ref:`AdvancedPassword
    <prototypes.prototypeIdentifier.formelementsdefinition.advancedpassword>`


..  _concepts-formelements-html5:

HTML5 special input elements
----------------------------

The form framework provides dedicated elements for HTML5 input types. They
render browser-native inputs and map submitted values to server-side validators.

..  _formelements-date:

Date
~~~~

Browser-native date selection is provided by `Date`, rendering an
:html:`<input type="date">` field. In the backend, TYPO3 parses the submitted
value according to :yaml:`properties.displayFormat`.

..  note::
    The element type is named `Date`, not `DatePicker`.

..  _formelements-date-properties-displayformat:

..  confval:: properties.displayFormat
    :name: formelement-date-properties-displayformat
    :type: string
    :default: `'d.m.Y'`

    The PHP date format string used to format and parse date values for display
    and processing (for example, `d.m.Y` or `Y-m-d`).

..  code-block:: yaml

    renderables:
      -
        identifier: booking-date
        label: 'Desired booking date'
        type: Date
        properties:
          displayFormat: 'd.m.Y'
          elementDescription: 'Select an available date from the calendar.'
          fluidAdditionalAttributes:
            min: '2026-04-01'
            max: '2026-06-30'
            step: '1'
        validators:
          -
            identifier: NotEmpty
          -
            identifier: DateRange
            options:
              minimum: '2026-04-01'
              maximum: '2026-06-30'

*   Setup reference: :ref:`Date
    <prototypes.prototypeIdentifier.formelementsdefinition.date>`

..  _formelements-email:

Email
~~~~~

`Email` produces an :html:`<input type="email">` field for collecting email
addresses.

..  code-block:: yaml

    renderables:
      -
        identifier: customer-email
        label: 'Email address'
        type: Email
        properties:
          fluidAdditionalAttributes:
            autocomplete: 'email'
        validators:
          -
            identifier: NotEmpty
          -
            identifier: EmailAddress

*   Setup reference: :ref:`Email
    <prototypes.prototypeIdentifier.formelementsdefinition.email>`

..  _formelements-number:

Number
~~~~~~

Numeric values are captured with `Number`, rendering an
:html:`<input type="number">` field.

..  code-block:: yaml

    renderables:
      -
        identifier: attendees-count
        label: 'Number of attendees'
        type: Number
        defaultValue: '1'
        properties:
          fluidAdditionalAttributes:
            min: '1'
            max: '50'
            step: '1'
        validators:
          -
            identifier: NumberRange
            options:
              minimum: 1
              maximum: 50

*   Setup reference: :ref:`Number
    <prototypes.prototypeIdentifier.formelementsdefinition.number>`

..  _formelements-telephone:

Telephone
~~~~~~~~~

`Telephone` renders an :html:`<input type="tel">` field for contact telephone
numbers.

..  code-block:: yaml

    renderables:
      -
        identifier: phone-number
        label: 'Phone number'
        type: Telephone
        properties:
          fluidAdditionalAttributes:
            autocomplete: 'tel'

*   Setup reference: :ref:`Telephone
    <prototypes.prototypeIdentifier.formelementsdefinition.telephone>`

..  _formelements-url:

Url
~~~

Web addresses are captured through `Url`, which outputs an
:html:`<input type="url">` field.

..  code-block:: yaml

    renderables:
      -
        identifier: website
        label: 'Company website'
        type: Url
        properties:
          fluidAdditionalAttributes:
            autocomplete: 'url'

*   Setup reference: :ref:`Url
    <prototypes.prototypeIdentifier.formelementsdefinition.url>`


..  _concepts-formelements-selection:

Selection and choice elements
-----------------------------

Selection elements let users choose between predefined options.

..  _concepts-formelements-selection-common-properties:

Common selection properties
~~~~~~~~~~~~~~~~~~~~~~~~~~~

The following properties are shared by `RadioButton`, `SingleSelect`,
`MultiCheckbox`, and `MultiSelect`:

..  _formelements-selection-properties-options:

..  confval:: properties.options
    :name: formelement-selection-properties-options
    :type: array
    :required: true

    An associative array of key-value pairs defining the available options.
    The array key represents the submitted value, and the corresponding value
    represents the human-readable label displayed in the frontend:

    ..  code-block:: yaml

        renderables:
          -
            identifier: inquiry-type
            label: 'Inquiry type'
            type: RadioButton
            properties:
              options:
                consulting: 'Project consulting'
                relaunch: 'Website relaunch'
                maintenance: 'Support and maintenance'

..  _formelements-selection-properties-prependoptionlabel:

..  confval:: properties.prependOptionLabel
    :name: formelement-selection-properties-prependoptionlabel
    :type: string
    :default: `''`

    Specifies an unselected placeholder option rendered at the top of select
    dropdowns (for example, `'-- Please select --'`). Supported by
    `SingleSelect`, `MultiSelect`, and `CountrySelect`.

..  _formelements-selection-properties-prependoptionvalue:

..  confval:: properties.prependOptionValue
    :name: formelement-selection-properties-prependoptionvalue
    :type: string
    :default: `''`

    Specifies the submitted value associated with the placeholder option
    defined in `properties.prependOptionLabel` (typically an empty string `''`).

..  _formelements-radiobutton:

RadioButton
~~~~~~~~~~~

Selectable mutually exclusive choices are rendered by `RadioButton` as a group
of :html:`<input type="radio">` elements sharing the same name.

..  code-block:: yaml

    renderables:
      -
        identifier: inquiry-type
        label: 'Inquiry type'
        type: RadioButton
        defaultValue: relaunch
        properties:
          elementDescription: 'Select the primary category for your request.'
          options:
            consulting: 'Project consulting'
            relaunch: 'Website relaunch'
            maintenance: 'Support and maintenance'
        validators:
          -
            identifier: NotEmpty

*   Setup reference: :ref:`RadioButton
    <prototypes.prototypeIdentifier.formelementsdefinition.radiobutton>`

..  _formelements-checkbox:

Checkbox
~~~~~~~~

`Checkbox` provides a single :html:`<input type="checkbox">` field for boolean
yes-or-no toggles.

..  code-block:: yaml

    renderables:
      -
        identifier: privacy-policy
        label: 'I accept the privacy policy'
        type: Checkbox
        properties:
          elementDescription: 'Agreement is required to proceed.'
        validators:
          -
            identifier: NotEmpty

*   Setup reference: :ref:`Checkbox
    <prototypes.prototypeIdentifier.formelementsdefinition.checkbox>`

..  _formelements-multicheckbox:

MultiCheckbox
~~~~~~~~~~~~~

Multiple independent selections are handled by `MultiCheckbox`, grouping
related checkboxes under a shared identifier.

..  code-block:: yaml

    renderables:
      -
        identifier: interests
        label: 'Topics of interest'
        type: MultiCheckbox
        properties:
          options:
            security: 'Security advisories'
            releases: 'Release updates'
            events: 'Community events'

*   Setup reference: :ref:`MultiCheckbox
    <prototypes.prototypeIdentifier.formelementsdefinition.multicheckbox>`

..  _formelements-singleselect:

SingleSelect
~~~~~~~~~~~~

`SingleSelect` renders an HTML :html:`<select>` dropdown menu for selecting a
single item.

..  code-block:: yaml

    renderables:
      -
        identifier: department
        label: 'Department'
        type: SingleSelect
        properties:
          prependOptionLabel: '-- Please select department --'
          prependOptionValue: ''
          options:
            press: 'Press'
            logistics: 'Logistics'
            accounting: 'Accounting'
        validators:
          -
            identifier: NotEmpty

*   Setup reference: :ref:`SingleSelect
    <prototypes.prototypeIdentifier.formelementsdefinition.singleselect>`

..  _formelements-multiselect:

MultiSelect
~~~~~~~~~~~

Multiple items can be selected at once with `MultiSelect`, which creates an
HTML :html:`<select multiple>` list.

..  code-block:: yaml

    renderables:
      -
        identifier: skills
        label: 'Required skills'
        type: MultiSelect
        properties:
          fluidAdditionalAttributes:
            size: '4'
          options:
            typo3: 'TYPO3 CMS'
            fluid: 'Fluid Templating'
            extbase: 'Extbase Development'
            typescript: 'TypeScript'

*   Setup reference: :ref:`MultiSelect
    <prototypes.prototypeIdentifier.formelementsdefinition.multiselect>`

..  _formelements-countryselect:

CountrySelect
~~~~~~~~~~~~~

Localized country lists are provided by `CountrySelect`, querying the TYPO3
Country API automatically.

..  _formelements-countryselect-properties-prioritizedcountries:

..  confval:: properties.prioritizedCountries
    :name: formelement-countryselect-properties-prioritizedcountries
    :type: array
    :default: `[]`

    List of two-letter ISO 3166-1 alpha-2 country codes rendered at the top of
    the dropdown list for quick access (for example, `['DE', 'AT', 'CH']`).

..  _formelements-countryselect-properties-onlycountries:

..  confval:: properties.onlyCountries
    :name: formelement-countryselect-properties-onlycountries
    :type: array
    :default: `[]`

    List of country codes that should exclusively appear in the select options.
    All other countries are excluded.

..  _formelements-countryselect-properties-excludecountries:

..  confval:: properties.excludeCountries
    :name: formelement-countryselect-properties-excludecountries
    :type: array
    :default: `[]`

    List of country codes that should be filtered out from the selection list.

..  code-block:: yaml

    renderables:
      -
        identifier: residence-country
        label: 'Country of residence'
        type: CountrySelect
        defaultValue: DE
        properties:
          prependOptionLabel: '-- Select country --'
          prependOptionValue: ''
          prioritizedCountries:
            - DE
            - AT
            - CH
          excludeCountries:
            - RU
        validators:
          -
            identifier: NotEmpty

*   Configuration prototype:
    Defined in
    :file:`EXT:form/Configuration/Form/Base/FormElements/CountrySelect.yaml`.


..  _concepts-formelements-uploads:

File and media uploads
----------------------

Upload elements let frontend users attach binary files and images.

..  _formelements-fileupload:

FileUpload
~~~~~~~~~~

Binary file attachments are handled by `FileUpload`, creating an
:html:`<input type="file">` field backed by the File Abstraction Layer (FAL).
During multi-step forms, TYPO3 keeps uploads in temporary storage until the
final step completes successfully. Ensure that the target FAL folder configured
in :yaml:`properties.saveToFileMount` exists and grants write permissions.

Enable :yaml:`properties.allowRemoval: true` in multi-step forms so users can
delete an uploaded file before final submission.

..  _formelements-fileupload-properties-savetofilemount:

..  confval:: properties.saveToFileMount
    :name: formelement-fileupload-properties-savetofilemount
    :type: string
    :default: `'1:/user_upload/'`

    The target FAL storage and folder path where uploaded files are stored (for
    example, `1:/user_upload/applications/`).

..  _formelements-fileupload-properties-allowedmimetypes:

..  confval:: properties.allowedMimeTypes
    :name: formelement-fileupload-properties-allowedmimetypes
    :type: array
    :default: `[]`

    List of allowed MIME types accepted by the upload field.

..  _formelements-fileupload-properties-multiple:

..  confval:: properties.multiple
    :name: formelement-fileupload-properties-multiple
    :type: bool
    :default: `false`

    Whether users can select and upload multiple files at once.

..  _formelements-fileupload-properties-allowremoval:

..  confval:: properties.allowRemoval
    :name: formelement-fileupload-properties-allowremoval
    :type: bool
    :default: `false`

    Whether users can remove previously uploaded files prior to final form
    submission.

..  code-block:: yaml

    renderables:
      -
        identifier: resume
        label: 'Invoice PDF'
        type: FileUpload
        properties:
          saveToFileMount: '1:/user_upload/applications/'
          allowedMimeTypes:
            - application/pdf
            - application/msword
            - application/vnd.openxmlformats-officedocument.wordprocessingml.document
          multiple: false
          allowRemoval: true
        validators:
          -
            identifier: NotEmpty
          -
            identifier: FileSize
            options:
              maximum: 10M

*   Setup reference: :ref:`FileUpload
    <prototypes.prototypeIdentifier.formelementsdefinition.fileupload>`

..  _formelements-imageupload:

ImageUpload
~~~~~~~~~~~

Image handling is specialized in `ImageUpload`, which restricts uploads by
default to JPEG, PNG, and WebP formats. Uploaded image references can be
displayed with thumbnail previews in summary pages and email finishers.

..  _formelements-imageupload-properties-savetofilemount:

..  confval:: properties.saveToFileMount
    :name: formelement-imageupload-properties-savetofilemount
    :type: string
    :default: `'1:/user_upload/'`

    The target FAL storage and folder path for uploaded images.

..  _formelements-imageupload-properties-allowedmimetypes:

..  confval:: properties.allowedMimeTypes
    :name: formelement-imageupload-properties-allowedmimetypes
    :type: array

    List of allowed image MIME types. The prototype ships an empty list; the
    form editor offers `image/jpeg`, `image/png`, and `image/bmp`.

..  _formelements-imageupload-properties-multiple:

..  confval:: properties.multiple
    :name: formelement-imageupload-properties-multiple
    :type: bool
    :default: `false`

    Whether multiple images can be uploaded simultaneously.

..  _formelements-imageupload-properties-allowremoval:

..  confval:: properties.allowRemoval
    :name: formelement-imageupload-properties-allowremoval
    :type: bool
    :default: `false`

    Whether users can remove uploaded images before submitting.

..  code-block:: yaml

    renderables:
      -
        identifier: portrait
        label: 'Profile picture'
        type: ImageUpload
        properties:
          saveToFileMount: '1:/user_upload/portraits/'
          allowedMimeTypes:
            - image/jpeg
            - image/png
            - image/webp
          allowRemoval: true
        validators:
          -
            identifier: NotEmpty
          -
            identifier: FileSize
            options:
              maximum: 5M

*   Setup reference: :ref:`ImageUpload
    <prototypes.prototypeIdentifier.formelementsdefinition.imageupload>`


..  _concepts-formelements-special:

Special and presentation elements
---------------------------------

Presentation elements display non-input content or hidden technical data.

..  _formelements-statictext:

StaticText
~~~~~~~~~~

Static markup, section dividers, or explanatory hints are embedded directly into
a form step using `StaticText`. The element generates no submitted form value.

..  _formelements-statictext-properties-text:

..  confval:: properties.text
    :name: formelement-statictext-properties-text
    :type: string
    :required: true

    The static content or HTML markup rendered in the form step.

..  code-block:: yaml

    renderables:
      -
        identifier: instructions
        label: 'Instructions'
        type: StaticText
        properties:
          text: '<p>Please complete all required fields before continuing.</p>'

*   Setup reference: :ref:`StaticText
    <prototypes.prototypeIdentifier.formelementsdefinition.statictext>`

..  _formelements-contentelement:

ContentElement
~~~~~~~~~~~~~~

Existing :sql:`tt_content` records can be inserted into a form step using
`ContentElement`. This allows reusing shared disclaimer callouts or media
elements managed in the backend page module.

..  _formelements-contentelement-properties-contentelementuid:

..  confval:: properties.contentElementUid
    :name: formelement-contentelement-properties-contentelementuid
    :type: int|string
    :required: true

    The UID of the `tt_content` record to render. Can also be a dynamic
    reference in curly braces (for example, `{field}`).

..  code-block:: yaml

    renderables:
      -
        identifier: help-banner
        label: 'Help banner'
        type: ContentElement
        properties:
          contentElementUid: 42

*   Setup reference: :ref:`ContentElement
    <prototypes.prototypeIdentifier.formelementsdefinition.contentelement>`

..  _formelements-hidden:

Hidden
~~~~~~

Technical parameters such as campaign identifiers or tracking tokens are passed
via `Hidden`, which renders an :html:`<input type="hidden">` field.

..  code-block:: yaml

    renderables:
      -
        identifier: campaign-id
        label: 'Campaign ID'
        type: Hidden
        defaultValue: 'newsletter-sidebar'

*   Setup reference: :ref:`Hidden
    <prototypes.prototypeIdentifier.formelementsdefinition.hidden>`

..  _formelements-honeypot:

Honeypot
~~~~~~~~

Spam protection is provided by `Honeypot`, rendering an invisible trap field
for automated bots. When this field contains a value upon submission,
validation fails, the form is displayed again, and no finisher runs.

..  note::

    Unlike standard form elements, the honeypot element is managed at runtime
    by the form framework. It must **not** be defined in the
    :yaml:`renderables` collection of your form definition.

By default, honeypot protection is enabled automatically for all forms. You can
configure or disable it on the root
:ref:`Form <concepts-formelements-hierarchy-form>` element under
:yaml:`renderingOptions.honeypot`:

..  code-block:: yaml

    identifier: contact-form
    label: 'Contact form'
    prototype: standard
    type: Form
    renderingOptions:
      honeypot:
        enable: true
        formElementToUse: Honeypot
    renderables:
      -
        identifier: page-1
        label: 'Step 1'
        type: Page
        # Form elements reside here

To disable honeypot spam protection (for example, when using static page caching
extensions), set :yaml:`renderingOptions.honeypot.enable: false`.

*   Setup reference: :ref:`renderingOptions.honeypot.enable
    <prototypes.prototypeIdentifier.formelementsdefinition.form.renderingoptions.honeypot.enable>`
*   Configuration prototype:
    Defined in
    :file:`EXT:form/Configuration/Form/Base/FormElements/Honeypot.yaml`.
