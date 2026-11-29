.. include:: /Includes.rst.txt

.. _important-111656-1795946554:

=====================================================================
Important: #111656 - Finisher option placeholders are resolved safely
=====================================================================

See :issue:`111656`

Description
===========

Finisher options of EXT:form may contain placeholders such as
:yaml:`{email}` or :yaml:`{SaveToDatabase.insertedUids.0}`. The resolution of
these placeholders has been changed as follows:

*   Placeholders are substituted only once. A submitted value that contains a
    placeholder, for example :yaml:`{subject}`, is used literally and is no
    longer resolved.

*   A placeholder path is only resolved by array keys, getter methods
    (prefixed with :php:`get`, :php:`is`, :php:`has` or :php:`can`) and
    public properties. Other methods of objects are no longer called. Only
    the dot notation is supported, a bracket notation like
    :yaml:`{checkboxes[1]}` is no longer resolved.

*   The request, the response, the form session, sites, file storages,
    folders and storage drivers are neither resolved nor traversed. For
    example, :yaml:`{request.attributes.site.configuration.base}` is no
    longer resolved.

Placeholders that can not be resolved remain unchanged in the option value.
Form element values, finisher variables, :yaml:`{__currentTimestamp}` and
other getter-based paths, for example :yaml:`{label}` or
:yaml:`{upload.originalResource.name}`, keep working.

Installations that need values of the request or the site in finisher
options must provide them explicitly. A custom finisher, placed before the
finishers that use the values, can add them as finisher variables:

..  code-block:: php

    final class SiteDataFinisher extends AbstractFinisher
    {
        protected function executeInternal()
        {
            $site = $this->finisherContext->getRequest()->getAttribute('site');
            $this->finisherContext->getFinisherVariableProvider()->addOrUpdate(
                'SiteData',
                'title',
                $site->getConfiguration()['websiteTitle'] ?? ''
            );
            return null;
        }
    }

The value is then available as :yaml:`{SiteData.title}` in the options of
all following finishers.

.. index:: ext:form, YAML, Frontend, NotScanned
