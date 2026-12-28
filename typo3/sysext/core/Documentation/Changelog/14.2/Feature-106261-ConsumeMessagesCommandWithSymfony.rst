..  include:: /Includes.rst.txt

..  _feature-106261-1762614000:

=========================================================================================
Feature: #106261 - Align command line arguments of message consumer with Symfony original
=========================================================================================

See :issue:`106261`

Description
===========

This change aligns the command line arguments of the TYPO3 Console
`messenger:consume` command with the original Symfony Messenger
implementation.

The following new options have been added:

*   :bash:`--limit` / :bash:`-l`: Limits the number of received messages.
*   :bash:`--failure-limit` / :bash:`-f`: Limits the number of failed
    messages the worker can consume.
*   :bash:`--memory-limit` / :bash:`-m`: Sets the memory limit available
    to the worker.
*   :bash:`--time-limit` / :bash:`-t`: Sets the time limit in seconds
    during which the worker can handle new messages.
*   :bash:`--bus` / :bash:`-b`: Specifies the name of the bus to which
    received messages are dispatched.
*   :bash:`--all`: Consumes messages from all receivers.
*   :bash:`--keepalive`: Uses the transport keepalive mechanism, if
    implemented.

Scheduler integration
=====================

The command can be configured as a scheduler task in TYPO3, enabling
automated consumption of messages from the configured transports. This is
particularly useful for processing asynchronous messages in the
background.

This integration helps projects adopt asynchronous message handling by
providing a reliable way to process messages without manual
intervention. Messages can be dispatched asynchronously during normal
request handling and consumed in the background by the scheduler task,
improving application performance and user experience.

..  important::

    The :bash:`messenger:consume` command blocks other scheduler tasks
    from executing while it is running. It is therefore strongly
    recommended to set the :bash:`--time-limit` option to a value lower
    than the scheduler's cron interval.

    For example, if the scheduler runs every 5 minutes (300 seconds),
    set the time limit to 240 seconds (4 minutes) to ensure the task
    completes before the next scheduler run and allows other tasks to
    execute.

Running several workers with systemd
====================================

If the server allows own services, let a process manager run the command
instead of the scheduler. The workers then handle messages without waiting
for the next scheduler run, do not block other tasks, and several of them
can work in parallel.

With systemd, a template unit is enough to start any number of workers. The
part after the :bash:`@` is the name of the instance and can be chosen
freely:

..  code-block:: ini
    :caption: /etc/systemd/system/typo3-messenger@.service

    [Unit]
    Description=TYPO3 message worker %i
    After=network-online.target
    Wants=network-online.target
    PartOf=typo3-messenger.target
    # Keep trying, for example while the database is not available
    StartLimitIntervalSec=0

    [Service]
    User=www-data
    Group=www-data
    WorkingDirectory=/var/www/example.org
    ExecStart=/usr/bin/php vendor/bin/typo3 messenger:consume doctrine --time-limit=3600 --memory-limit=256M
    # Also start the worker again after it has reached a limit
    Restart=always
    RestartSec=5
    # Longer than the longest message takes
    TimeoutStopSec=300

    [Install]
    WantedBy=typo3-messenger.target

..  code-block:: ini
    :caption: /etc/systemd/system/typo3-messenger.target

    [Unit]
    Description=All TYPO3 message workers

    [Install]
    WantedBy=multi-user.target

The target groups the workers. These commands start three of them, now and
after each reboot:

..  code-block:: bash

    systemctl daemon-reload
    systemctl enable typo3-messenger@{1..3}.service
    systemctl enable --now typo3-messenger.target

A worker keeps the code and the configuration it was started with. Restart
all workers after each deployment:

..  code-block:: bash

    systemctl restart typo3-messenger.target

Some notes on this setup:

*   The Doctrine transport hands each message to one worker only. With
    several workers, messages are not necessarily finished in the order they
    were dispatched.
*   With the PHP extension :php:`pcntl`, a worker finishes the current
    message before it stops. Without it, the message is interrupted.
*   Use the same user as the web server, so that both can write the same
    files and caches.
*   Messages of another transport can be handled by workers of their own, so
    that they do not wait behind slow ones. Copy the template to a second
    file, for example :file:`typo3-messenger-import@.service`, and change
    the name of the transport.

Usage
=====

Consume messages from a specific receiver:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume my_receiver

Consume messages with a message limit:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume my_receiver --limit=10

Stop the worker after 2 failed messages:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume my_receiver --failure-limit=2

Stop the worker when the memory limit is exceeded:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume my_receiver --memory-limit=128M

Stop the worker after a time limit:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume my_receiver --time-limit=3600

Consume from specific queues only:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume my_receiver --queues=fasttrack

Consume from all configured receivers:

..  code-block:: bash

    vendor/bin/typo3 messenger:consume --all

..  index:: PHP-API, ext:core
