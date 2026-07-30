..  include:: /Includes.rst.txt

..  _feature-107307-1785920447:

========================================
Feature: #107307 - Mail profile per site
========================================

See :issue:`107307`

Description
===========

A site can now send its emails through its own mail provider. The new site setting
:yaml:`email.mailProfile` references one of the named mail profiles introduced
with :ref:`feature-110337-1785920446`, so that each site of a multi-site installation
can use its own SMTP server, sender address or spool.

:php:`\TYPO3\CMS\Core\Mail\MailerFactory` resolves the profile of a site with the two
new methods :php:`getMailerForSite()` and :php:`getMailerForRequest()`. Both fall back
to the globally configured mailer when the site does not reference a profile, or when
the request has no site. Frontend requests always have a site, backend requests have
the site of the page they belong to, and the command line has no request at all.

The frontend password recovery of EXT:felogin and the email finisher of EXT:form use
the profile of the site the request belongs to. The password recovery email is sent
from the :php:`defaultMailFromAddress` and :php:`defaultMailFromName` of that
profile, unless :typoscript:`plugin.tx_felogin_login.settings.email_from` and
:typoscript:`plugin.tx_felogin_login.settings.email_fromName` define a sender, and
its reply-to address is the :php:`defaultMailReplyToAddress` of the profile.

Impact
======

Define the profiles in :file:`config/system/settings.php`, include the site set
:yaml:`typo3/email`, which defines the setting, and reference one of the profiles in
the settings of a site, either in the :guilabel:`Sites` backend module or in
:file:`config/sites/<identifier>/settings.yaml`:

..  code-block:: yaml
    :caption: config/sites/my-site/settings.yaml

    email:
      mailProfile: site-a

Extensions that send emails within a site context resolve the mailer from the request:

..  code-block:: php

    use Psr\Http\Message\ServerRequestInterface;
    use TYPO3\CMS\Core\Mail\FluidEmail;
    use TYPO3\CMS\Core\Mail\MailerFactory;

    final readonly class NotificationService
    {
        public function __construct(private MailerFactory $mailerFactory) {}

        public function notify(ServerRequestInterface $request, FluidEmail $email): void
        {
            $this->mailerFactory->getMailerForRequest($request)->send($email);
        }
    }

Injecting :php:`\TYPO3\CMS\Core\Mail\MailerInterface` keeps sending through the global
mail configuration, which is the expected behavior on the command line and for emails
that do not belong to a site. Only code that has a request or a site at hand should
resolve the mailer through the factory. The sender defaults of a profile apply to
emails that do not set a sender of their own.

All other emails sent by the Core, such as backend login notifications, the backend
password reset or workspace stage notifications, keep using the global mail
configuration.

A site that references a profile which does not exist is treated like a site without
a profile: its emails are sent through the global mail configuration and a warning is
logged. This way a renamed profile does not stop a site from sending emails at all.

..  index:: PHP-API, Frontend, YAML, ext:core
