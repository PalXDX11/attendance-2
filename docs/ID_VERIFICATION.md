# ID registration and face sign-in

When an administrator adds an employee, the employee must complete a webcam face enrollment before the employee record is created. When the employee later registers and an administrator approves the registration, the submitted face descriptor must match the one enrolled for that employee. New administrator accounts also require the new administrator's face enrollment before the account is created. Face descriptors are checked for duplicates against existing enrollments.

Employee registration asks for the front and back of a Philippine ID. The browser uses OCR to suggest ID details; the registrant must check and can correct the suggestions. An administrator reviews both ID sides before approving the employee account. The registration face descriptor is compared with the employee's pre-enrollment when one exists, then saved as the account's private face template. Legacy employee records without a pre-enrollment continue to use the descriptor captured during registration approval.

At sign-in, the browser requires a webcam capture and PHP compares its descriptor with the account's saved face template before creating a session. Sign-in no longer creates a face enrollment automatically. Accounts without a saved face template cannot sign in until correctly enrolled.

The browser performs a basic blink-or-head-movement check before capturing a face. This is not a trusted liveness service and can be fooled by replayed video or other attacks; it cannot guarantee that the person is physically present or prove identity. Face matching can also produce false matches or rejections due to lighting, camera quality, or changes in appearance. Keep passwords and other access controls enabled, and do not treat this as high-assurance identity proof.

## Runtime requirements

- No Docker, paid API, or separate local service is needed.
- Webcam access works on `localhost`/XAMPP or an HTTPS site, and the browser must have camera permission.
- The browser needs an internet connection to load the pinned face-matching/OCR libraries and their model data from public CDNs/model hosts. Face and ID images are processed in the browser and are posted only to this application; those hosts receive library/model requests, not the images.
- OCR is best-effort and currently suggests the full name only. Always verify it against the ID.

## Storage and review

Image files and metadata live under `storage/verification/`, outside the public app routes and denied by the storage `.htaccess`. The admin-only image endpoint serves pending registration images. An employee's initial face descriptor is temporarily stored under `storage/verification/employee_faces/`; after approval, the account template is stored under `storage/verification/faces/`. Face templates are removed when the employee record is deleted. Rejected/expired registration photos are deleted. Sign-in photos are kept for up to 30 days for admin review and cleaned up when login or the registrations page runs.

Treat face descriptors and ID photos as sensitive biometric/personal data. Restrict access to the XAMPP computer and backups, use HTTPS outside localhost, obtain the registrant's consent, and follow your organization's retention and privacy requirements. If face-model versions are changed, existing enrollments may need to be recreated.
