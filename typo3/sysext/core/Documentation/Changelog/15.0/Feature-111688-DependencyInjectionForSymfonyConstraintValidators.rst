..  include:: /Includes.rst.txt

..  _feature-111688-1796043444:

=========================================================================
Feature: #111688 - Dependency injection for Symfony constraint validators
=========================================================================

See :issue:`111688`

Description
===========

Extbase validates properties annotated with Symfony constraints, for example
:php:`#[Assert\Length]`, through the Symfony Validator component. The
validators behind those constraints are now resolved from the Symfony
dependency injection container instead of being instantiated with
:php:`new` and without arguments.

All classes implementing
:php:`\Symfony\Component\Validator\ConstraintValidatorInterface`, usually by
extending :php:`\Symfony\Component\Validator\ConstraintValidator`, that are
located in the :file:`Classes/` directory of an extension are autoconfigured
and tagged with `extbase.constraint_validator`. This requires `autoconfigure`
to be enabled in the :file:`Configuration/Services.yaml` of the extension,
which is the default in TYPO3 extensions:

..  code-block:: yaml
    :caption: EXT:my_extension/Configuration/Services.yaml

    services:
      _defaults:
        autowire: true
        autoconfigure: true
        public: false

      MyVendor\MyExtension\:
        resource: '../Classes/*'

A constraint validator can therefore receive services as constructor
arguments:

..  code-block:: php
    :caption: EXT:my_extension/Classes/Validation/NoBlockedWord.php

    namespace MyVendor\MyExtension\Validation;

    use Symfony\Component\Validator\Constraint;

    #[\Attribute(\Attribute::TARGET_PROPERTY)]
    final class NoBlockedWord extends Constraint
    {
        public string $message = 'The word {{ word }} is not allowed.';
    }

..  code-block:: php
    :caption: EXT:my_extension/Classes/Validation/NoBlockedWordValidator.php

    namespace MyVendor\MyExtension\Validation;

    use Symfony\Component\Validator\Constraint;
    use Symfony\Component\Validator\ConstraintValidator;

    final class NoBlockedWordValidator extends ConstraintValidator
    {
        public function __construct(
            private readonly BlockedWordRepository $blockedWordRepository,
        ) {}

        public function validate(mixed $value, Constraint $constraint): void
        {
            foreach ($this->blockedWordRepository->findAll() as $word) {
                if (str_contains((string)$value, $word)) {
                    $this->context->buildViolation($constraint->message)
                        ->setParameter('{{ word }}', $word)
                        ->addViolation();
                }
            }
        }
    }

..  code-block:: php
    :caption: EXT:my_extension/Classes/Domain/Model/Comment.php

    namespace MyVendor\MyExtension\Domain\Model;

    use MyVendor\MyExtension\Validation\NoBlockedWord;
    use TYPO3\CMS\Extbase\DomainObject\AbstractEntity;

    class Comment extends AbstractEntity
    {
        #[NoBlockedWord]
        protected string $text = '';
    }

Constraints whose validator is looked up by a service identifier, most
notably Symfony's :php:`\Symfony\Component\Validator\Constraints\Expression`,
work as well. The service `validator.expression` is registered by Extbase.

Impact
======

Constraint validators of extensions can use constructor injection. The
:php:`Expression` constraint, which previously failed because its validator
could not be found, can now be used on properties of Extbase domain models.

Constraint validators registered as services are shared: the same instance
validates every value. Symfony passes a fresh execution context to each call
through :php:`initialize()`, but any other state a validator keeps in its own
properties survives between calls, so constraint validators should be
stateless.

Constraint validators that are not registered as services behave as before
and are instantiated with :php:`new` without arguments. This is the case for
the validators shipped with Symfony, for validators of extensions that do not
enable `autoconfigure`, and for validators excluded from the container, for
example with the :php:`#[\Symfony\Component\DependencyInjection\Attribute\Exclude]`
attribute.

Code that instantiates
:php:`\TYPO3\CMS\Extbase\Validation\Validator\ConstraintDecoratingValidator`
directly, without the new optional second constructor argument, keeps the
previous behavior and uses a validator without access to the container.

..  index:: PHP-API, NotScanned, ext:extbase
