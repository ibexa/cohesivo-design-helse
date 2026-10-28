# The member edit form on My profile carries a role field that is applied on save

**Package and version seen:** `ibexa/corporate-account` 6.0.x-dev.

## Summary

The customer portal's "My profile" edit page reuses the form that a company administrator uses to edit a member. That form includes a required `role` choice, and the form processor applies a changed role. Nothing in the controller or processor distinguishes editing oneself from editing someone else, so a member can post a different `role` with their own profile form. Whether the change takes effect then depends on the `role/assign` permission of that member, which this report did not exercise.

## Steps to reproduce

1. Sign in to the customer portal as a member of a company and open `<siteaccess>/customer-portal/my-profile/edit`.
2. Submit the form with the `role` field set to another corporate role. A design that hides the field still submits it (it is a required field of the form), and a hand-written POST can set any value among the corporate roles offered by the choice type.
3. The processor compares the posted role to the member's current role and, if different, calls `setMemberRole()`.

The effect (role changed, or a permission error) was derived from the code. It was not tried on the observed install, because that needs a member whose roles include `role/assign`.

## Expected

On "My profile" the role is read-only: it is not part of the form, or it is ignored for a self-edit. Changing a role is a company-administration action with its own form and permission check.

## Actual

The role is part of the self-edit form and is saved when it differs from the current one.

## Evidence

- `vendor/ibexa/corporate-account/src/bundle/Resources/config/routing_customer_portal.yaml:66-69`: `my-profile/edit` route to `MyProfileController::editAction`.
- `vendor/ibexa/corporate-account/src/bundle/Controller/CorporatePortal/MyProfileController.php:56-70`: loads the current member, builds the edit form and dispatches the form action for it.
- `vendor/ibexa/corporate-account/src/lib/Form/MemberFormFactory.php:51-70`: `getEditForm()` builds `MemberEditType`.
- `vendor/ibexa/corporate-account/src/lib/Form/Type/Member/MemberEditType.php:30-33`: the `role` field (`MemberRoleChoiceType`).
- `vendor/ibexa/corporate-account/src/lib/Form/Type/Member/MemberRoleChoiceType.php:43-47`: the choices are all corporate roles, loaded with `sudo()`.
- `vendor/ibexa/corporate-account/src/lib/Form/Processor/MemberFormProcessor.php:80-103`: `processUpdate()`; lines 101-103 call `setMemberRole()` when the role differs.
- `vendor/ibexa/corporate-account/src/lib/MemberService.php:179-204`: `setMemberRole()` removes the assignment and assigns the new role, with no check that the actor may do so beyond the repository's own policy check.

## Suggested fix

Build the My profile form without the `role` field (a form option such as `include_role`, false for a self-edit), and in `processUpdate()` ignore a role for the current user. Keep the field on the administrator's member edit form.

## Helse workaround

The Helse My profile edit template (`src/bundle/Resources/views/themes/helse/customer_portal/profile/my_profile_edit.html.twig`) shows no role control and re-submits the member's current role, so a customer using the Helse pages does not change their role. This does not stop a hand-written request; the server-side fix is needed.

Observed on an Ibexa DXP 6.0.x-dev install with design-helse; the stock code path is cited above.
