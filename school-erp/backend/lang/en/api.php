<?php

declare(strict_types=1);

return [
    'problems' => [
        'validation' => [
            'title' => 'Please check the form',
            'detail' => 'Some fields need attention.',
        ],
        'unauthenticated' => [
            'title' => 'Sign in required',
            'detail' => 'Your session has ended. Please sign in again.',
        ],
        'forbidden' => [
            'title' => 'Not allowed',
            'detail' => 'You do not have permission to do this.',
        ],
        'not-found' => [
            'title' => 'Not found',
            'detail' => 'We could not find what you asked for.',
        ],
        'method-not-allowed' => [
            'title' => 'Not supported',
            'detail' => 'This action is not supported here.',
        ],
        'bad-request' => [
            'title' => 'Request not understood',
            'detail' => 'The request could not be processed.',
        ],
        'conflict' => [
            'title' => 'Cannot do this now',
            'detail' => 'The current state does not allow this action.',
        ],
        'payload-too-large' => [
            'title' => 'File too large',
            'detail' => 'The upload is larger than allowed.',
        ],
        'rate-limit' => [
            'title' => 'Too many requests',
            'detail' => 'Please wait a moment and try again.',
        ],
        'maintenance' => [
            'title' => 'Under maintenance',
            'detail' => 'The service will be back shortly.',
        ],
        'server-error' => [
            'title' => 'Something went wrong',
            'detail' => 'Please try again. If it continues, share the reference number with support.',
        ],
        'invalid-credentials' => [
            'title' => 'Sign-in failed',
            'detail' => 'The email or password is incorrect.',
        ],
        'login-locked' => [
            'title' => 'Too many attempts',
            'detail' => 'Sign-in is paused. Try again in :minutes minute(s).',
        ],
        'email-unverified' => [
            'title' => 'Email not confirmed',
            'detail' => 'Use "Forgot password" to confirm your email address and set a password.',
        ],
        'mfa-required' => [
            'title' => 'Verification code needed',
            'detail' => 'Enter the 6-digit code from your authenticator app.',
        ],
        'mfa-invalid' => [
            'title' => 'Wrong code',
            'detail' => 'The verification code is incorrect or already used.',
        ],
        'mfa-setup-required' => [
            'title' => 'Two-step verification needed',
            'detail' => 'Set up two-step verification to continue.',
        ],
        'mfa-already-enabled' => [
            'title' => 'Already on',
            'detail' => 'Two-step verification is already on.',
        ],
        'mfa-not-enabled' => [
            'title' => 'Not on',
            'detail' => 'Two-step verification is not on.',
        ],
        'mfa-mandatory' => [
            'title' => 'Required for this account',
            'detail' => 'Platform administrators cannot turn off two-step verification.',
        ],
        'no-active-school' => [
            'title' => 'No school selected',
            'detail' => 'Choose a school to continue. If none is listed, ask your school admin for access.',
        ],
        'not-a-member' => [
            'title' => 'No access to this school',
            'detail' => 'You are not an active member of this school.',
        ],
        'tenant-mismatch' => [
            'title' => 'Different school',
            'detail' => 'This request is for a different school than the one you are using.',
        ],
        'school-suspended' => [
            'title' => 'School access is paused',
            'detail' => 'This school is suspended. Please contact support.',
        ],
        'school-state' => [
            'title' => 'Cannot change status',
            'detail' => 'The school is not in a state that allows this.',
        ],
        'setup-incomplete' => [
            'title' => 'Setup is not finished',
            'detail' => 'Complete the required setup steps first.',
        ],
        'subscription-read-only' => [
            'title' => 'Read-only',
            'detail' => 'The subscription has ended. You can view your data but not change it.',
        ],
        'feature-not-enabled' => [
            'title' => 'Not in your plan',
            'detail' => 'This feature is available in the :plan plan.',
        ],
        'plan-limit-exceeded' => [
            'title' => 'Plan limit reached',
            'detail' => 'Your plan allows :max :limit.',
        ],
        'support-read-only' => [
            'title' => 'Read-only support access',
            'detail' => 'Support access cannot change school data.',
        ],
        'support-grant-expired' => [
            'title' => 'Support access ended',
            'detail' => 'This support grant has expired or was revoked.',
        ],
        'own-membership' => [
            'title' => 'Not on your own account',
            'detail' => 'Ask another administrator to change your own access.',
        ],
        'last-owner' => [
            'title' => 'A school needs an owner',
            'detail' => 'Give the School Owner role to someone else first.',
        ],
        'system-role' => [
            'title' => 'Default role',
            'detail' => 'Default roles can be renamed but not changed or deleted. Create a custom role instead.',
        ],
        'role-in-use' => [
            'title' => 'Role is in use',
            'detail' => 'Remove this role from all members and invitations first.',
        ],
        'invitation-invalid' => [
            'title' => 'Invitation not valid',
            'detail' => 'This invitation has expired or was already used. Ask your school to send a new one.',
        ],
        'invitation-closed' => [
            'title' => 'Invitation closed',
            'detail' => 'This invitation was already accepted or cancelled.',
        ],
        'primary-branch' => [
            'title' => 'Main branch',
            'detail' => 'The main branch cannot be made inactive.',
        ],
        'session-closed' => [
            'title' => 'Year is closed',
            'detail' => 'A closed academic year cannot be changed.',
        ],
        'session-not-draft' => [
            'title' => 'Cannot start this year',
            'detail' => 'Only a year that has not started can be started.',
        ],
        'session-without-classes' => [
            'title' => 'No classes yet',
            'detail' => 'Add classes to this year before starting it.',
        ],
        'class-in-use' => [
            'title' => 'Class has sections',
            'detail' => 'Remove its sections first.',
        ],
        'section-in-use' => [
            'title' => 'Section is in use',
            'detail' => 'Students or teachers belong to this section, so it is kept for the record.',
        ],
        'subject-has-teacher' => [
            'title' => 'Subject has a teacher',
            'detail' => 'End the teacher\'s assignment before removing the subject.',
        ],
        'item-in-use' => [
            'title' => 'Still in use',
            'detail' => 'Classes use this. Remove it from them first.',
        ],
        'possible-duplicate' => [
            'title' => 'Already on the register?',
            'detail' => 'A student with this name and date of birth exists: :numbers.',
        ],
        'student-left' => [
            'title' => 'Student has left',
            'detail' => 'This student is no longer active.',
        ],
        'student-active' => [
            'title' => 'Still at school',
            'detail' => 'This student is already active.',
        ],
        'student-not-placed' => [
            'title' => 'No class this year',
            'detail' => 'Give the student a class in the running year first.',
        ],
        'primary-guardian' => [
            'title' => 'Main guardian',
            'detail' => 'Make someone else the main guardian first.',
        ],
        'photo-consent-missing' => [
            'title' => 'No consent for a photo',
            'detail' => 'Record the guardian\'s consent for a photo first.',
        ],
        'import-nothing-valid' => [
            'title' => 'Nothing to add',
            'detail' => 'No row in this file can be added. Correct it and upload it again.',
        ],
        'import-already-used' => [
            'title' => 'Already used',
            'detail' => 'This upload was already added or has expired. Upload the file again.',
        ],
        'enquiry-converted' => [
            'title' => 'Already an application',
            'detail' => 'This enquiry was turned into an application. Change the application instead.',
        ],
        'application-decided' => [
            'title' => 'Already decided',
            'detail' => 'The details cannot change after a decision.',
        ],
        'application-step' => [
            'title' => 'Not possible at this step',
            'detail' => 'The application has moved on. Reload the page to see its current step.',
        ],
        'documents-missing' => [
            'title' => 'Papers missing',
            'detail' => 'Check these papers first: :names.',
        ],
        'attendance-locked' => [
            'title' => 'Attendance is locked',
            'detail' => 'The time for marking this day is over. Ask for a correction instead.',
        ],
        'attendance-not-a-school-day' => [
            'title' => 'Not a school day',
            'detail' => 'Attendance can only be marked for a past or present school day of this year.',
        ],
        'attendance-still-open' => [
            'title' => 'Still open',
            'detail' => 'This day can still be marked. No correction is needed.',
        ],
        'correction-pending' => [
            'title' => 'Already asked',
            'detail' => 'A correction for this day is already waiting for a decision.',
        ],
        'correction-decided' => [
            'title' => 'Already decided',
            'detail' => 'Someone has already decided this correction.',
        ],
        'correction-own' => [
            'title' => 'Someone else must decide',
            'detail' => 'You asked for this correction, so another person must approve it.',
        ],
    ],
    'limits' => [
        'students' => 'students',
        'staff' => 'staff members',
        'branches' => 'branch(es)',
    ],
    'session_overlap' => 'These dates overlap with :name.',
    'session_end_before_start' => 'The year must end after it starts.',
    'classes_exist' => 'Already in this year: :names.',
    'subject_twice' => 'A subject is listed twice.',
    'subject_not_taught' => 'This subject is not taught in this section.',
    'not_a_teacher' => 'Choose an active staff member of this school.',
    'image_unreadable' => 'This image could not be read.',
    'roll_no_taken' => 'Roll number :number is taken in this section.',
    'section_full' => 'This section is full (:capacity students).',
    'section_other_year' => 'Choose a section of the same year.',
    'guardian_twice' => 'This guardian is already linked to the student.',
    'not_a_guardian' => 'Choose one of the student\'s guardians.',
    'primary_guardian_needed' => 'A student needs one main guardian. Choose another one instead.',
    'left_before_admitted' => 'The leaving date is before the admission date.',
    'section_not_applied_for' => 'Choose a section of the class and year applied for.',
    'application_class_fixed' => 'The papers were already checked for this class. Withdraw this application and make a new one.',
    'not_in_section' => 'A student in this list is not in the section on that day. Reload the page.',
    'not_enrolled_then' => 'The student was not in this class on that day.',
    'attendance_same' => 'This is already the mark for that day.',
    'promotion_not_waiting' => 'This student was already moved or has left. Reload the page.',
    'promotion_section' => 'Choose a section of Class :level in the new year.',
    'promotion_year' => 'Choose a later year than the class is in.',
    'import_unreadable' => 'This file could not be read. Use the blank sheet, saved as Excel (.xlsx) or CSV.',
    'import' => [
        'missing_columns' => 'Columns missing: :columns. Use the blank sheet.',
        'too_many_rows' => 'Upload at most :max students at a time.',
        'empty' => 'There are no students in this file.',
        'no_section' => 'There is no section :section in class :class this year.',
        'roll_taken' => 'This roll number is already used in the section.',
        'number_taken' => 'This admission number is already used.',
        'child_twice' => 'A student with this name and date of birth is already listed.',
    ],
    'unknown_field' => 'This field is not accepted.',
    'unknown_setting' => 'Unknown setting: :key.',
    'day_end_before_start' => 'School must end after it starts.',
    'phone' => 'Enter a valid 10-digit phone number.',
    'password' => [
        'length' => 'Use 12 to 128 characters.',
        'guessable' => 'This password is too easy to guess.',
    ],
    'password_wrong' => 'The password is incorrect.',
    'mfa_code_wrong' => 'The code is incorrect. Check that the time on your phone is correct.',
    'reset_link_invalid' => 'This reset link has expired or was already used.',
    'reset_sent' => 'If an account exists for this email, a reset link is on its way.',
    'role_not_assignable' => 'You cannot assign one of the selected roles.',
    'permissions_owner_only' => 'Only the School Owner can grant: :permissions.',
    'role_name_taken' => 'A role with this name already exists.',
    'already_member' => 'This person is already a member of your school.',
    'already_invited' => 'This person already has a pending invitation.',
    'mail' => [
        'invite' => [
            'subject' => 'You are invited to :school',
            'body' => ':school has invited you to its School ERP account.',
            'action' => 'Accept invitation',
            'expiry' => 'This link works once and expires in :days days. If you did not expect it, ignore this email.',
        ],
        'reset' => [
            'subject' => 'Reset your password',
            'body' => 'We received a request to reset your password.',
            'action' => 'Reset password',
            'expiry' => 'This link expires in :minutes minutes. If you did not ask for it, ignore this email.',
        ],
    ],
];
