# Render deployment

This is an untested deployment configuration for the existing Laravel / React application. It does not create resources until you apply the Blueprint in Render. Review pricing, resource names, and region first. The default uses a paid single-instance web service in Frankfurt, managed PostgreSQL, and a 5 GB persistent disk for candidate photos. The disk prevents horizontal scaling; move uploads to shared object storage before scaling.

1. Connect GitHub to Render and create a Blueprint from this repository's main branch.
2. Supply real SMTP credentials in Render, not in Git. Voter login verification and password recovery need working mail delivery.
3. Confirm deployment logs and /up, then open the actual Render-assigned HTTPS URL and check the sign-in screen. APP_URL defaults to RENDER_EXTERNAL_URL.
4. Add the purchased domain in the service's Custom Domains settings, follow Render's DNS instructions, verify HTTPS, and set APP_URL to the exact canonical HTTPS URL in Render. Redeploy and verify redirects and authentication.
5. Before accepting real ballots, verify PostgreSQL migration compatibility, provision authorized initial administrator accounts securely, configure the real election and voter roster, import approved photos, test MFA, password recovery, vote submission, duplicate-vote prevention, results, backups/restoration and load capacity. Do not run the synthetic seeders in production. Existing local records and uploads were intentionally not included in Git. Do not overwrite or rotate the persistent encryption key; securely back it up.

No production credentials or election data are committed. A live sign-in page alone does not establish readiness for a real election.
