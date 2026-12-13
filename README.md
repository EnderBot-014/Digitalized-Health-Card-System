# DIGITALIZED HEALTH CARD SYSTEM

A municipal web platform designed to digitize the City Health Office health card application lifecycle, supporting category-specific document submissions, automated release date scheduling, mandatory food safety seminar bookings, login-free exception handling, and immutable database-level audit tracking.

# PROJECT OVERVIEW

The Digitalized Health Card System replaces manual paper-based processing with a centralized web workflow for citizens and City Health Office personnel. Citizens can apply for health cards online, track release schedules, and resolve flagged requirements without creating full portal accounts, while administrators and health card employees manage verification queues, seminar rosters, and physical card releases.

# SUPPORTED HEALTH CARD CATEGORIES

The platform supports four distinct municipal health card categories:
- Green Card: Intended for general and non-food handlers; follows a standard medical and health clearance upload flow using StandardApplication.
- Yellow Card: Intended for food handlers; requires food handler clearance uploads plus a mandatory Food Safety Seminar booking using YellowCardApplication.
- Gray Card: Intended for tricycle and rickshaw drivers; requires a driver-specific flow with a valid driver's license and vehicle registration using StandardApplication.
- Pink Card: Intended for spa and salon workers; requires a clinic clearance upload flow tailored to personal care workers using StandardApplication.

# CORE FEATURES

Applicant Workflows:
- Category-Specific Application Flow (FR-01, FR-02): Dynamically presents required document upload fields based on the selected card category and generates a unique Application Reference Number sent via email upon submission.
- Food Safety Seminar Booking (FR-03): Allows Yellow Card applicants to view available seminar dates, blocks fully booked dates based on physical venue capacity via SeminarSchedule.isFullyBooked(), and supports rescheduling more than 24 hours prior to the session.
- Dynamic Release Date Calculation and Lookup (FR-04, FR-05): Automatically computes card release dates via calculateReleaseDate() using category-specific lead times while pushing weekend and static holiday dates to the next business day, and lets applicants check release dates using their Reference Number.
- Login-Free Resubmission Portal (FR-07): Enables applicants whose submissions are flagged as Pending to upload replacement documents via resubmitDocument() by authenticating with their Application Reference Number and contact email.

# Administrator and Staff Workflows:
- Application Review and Pending Flags (FR-06): Allows administrators to flag incomplete or expired submissions as Pending via flagAsPending() with a mandatory reason, automatically notifying the applicant via email.
- Daily Seminar Roster Generation: Produces printable attendance rosters via generateRoster() for scheduled Yellow Card food safety seminars, outputting a "No attendees scheduled" watermark when no bookings exist for that date.
- Card Claiming and Queue Filtering (FR-08): Filters applications by card color and status, tracks physical card releases by Health Card Employees, and marks printed cards as Claimed via markAsClaimed() while blocking premature claims on unprinted cards.

# NON-FUNCTIONAL REQUIREMENTS AND QUALITY TARGETS

The system enforces four core non-functional requirements with measurable verification targets:
- NFR-01 (Auditability and Traceability): SQL database triggers record exact database commit timestamps in TrackingLog, unaffected by application server latency, targeting a 100% timestamp match rate under load testing (M1).
- NFR-02 (Data Privacy and Access Control): Mismatched Reference Number and email combinations return an HTTP 403 Forbidden response, and purging an Application cascade-deletes all child Document records, targeting a 0% unauthorized access rate (M2).
- NFR-03 (Storage and Payload Performance): Enforces a 5MB maximum file size limit via Document.validateSize() during object instantiation before database insertion, targeting a 100% rejection rate for files exceeding 5MB prior to any database hit (M3).
- NFR-04 (Database Integrity): Strict unique-ID constraints prevent duplicate applicant records during exception-handling resubmissions.

# SYSTEM ARCHITECTURE

The system implements a Layered Monolithic Architecture backed by a single shared City Health Office relational database to fit municipal hosting budgets while guaranteeing strict transactional consistency and centralized audit triggers.

In the runtime request flow, applicants and administrators interact through the Web and Mobile UI, which sends HTTPS requests to the API Controller. The API Controller validates incoming requests and routes method calls to the Health Card Domain, which encapsulates the Applications, Seminars, and Audit modules. The domain layer executes local transactions against the Shared City Health Office Relational Database, which serves as the single transaction boundary and runs attached SQL audit triggers directly on state changes.

# DOMAIN MODEL OVERVIEW

The object-oriented domain model organizes system entities and relationships as follows:
- User (Abstract Base): Holds userId and email, and is extended by Applicant (with phoneNumber, submitRequirements(), and resubmitDocument(docId)) and Administrator (with employeeId, flagAsPending(appId, reason), markAsClaimed(appId), and generateRoster(date)).
- Application (Abstract Base): Holds referenceNumber, status, and releaseDate with calculateReleaseDate(), and is extended by StandardApplication (with cardCategory for Green, Gray, and Pink cards) and YellowCardApplication (with bookSeminar(schedule)).
- Document: Holds documentId, fileName, fileSizeMB, and fileType with validateSize(), linked to Application via strict composition (one to many) so deleting an application destroys its uploaded files.
- SeminarSchedule: Holds scheduleId, seminarDate, and capacityLimit with isFullyBooked(), linked to YellowCardApplication via standard association (many to one).
- TrackingLog: Holds logId, timestamp, and actionTaken with recordCommit(), generated (one to many) via SQL database triggers on Application state changes.

# KEY ARCHITECTURAL AND MODELING DECISIONS

1. Centralized Audit Telemetry via Database Triggers: Audit logging is executed directly by SQL database triggers rather than application-layer code, guaranteeing an immutable audit trail with exact database commit timestamps even during network delays.
2. Inheritance on Application Instead of Applicant: Citizens can return in subsequent years and apply for different health card categories under a single long-term user profile without locking their account to one card type.
3. Strict Composition for Uploaded Documents: Application and Document are modeled as strict composition so purging an expired or rejected application automatically destroys sensitive medical and clearance files.
4. Decoupled Seminar Schedules: YellowCardApplication and SeminarSchedule use a standard association so applicant cancellations do not alter physical venue schedules or administrative rosters.

# SYSTEM ASSUMPTIONS AND CONSTRAINTS

The architecture operates under three baseline system assumptions:
- Multi-Year Citizen Records (A1): Citizens renew expired cards in subsequent years, resulting in multiple Application records linked to one verified user account.
- Pre-Database File Validation (A2): The 5MB upload limit is enforced at the domain object instantiation layer via Document.validateSize() before any database insertion is attempted.
- Static Municipal Holiday Calendar (A3): Release date calculations reference a static, manually updated database table of local public holidays rather than a live external calendar API.

# VERIFICATION AND AUTOMATED TESTING GATES

Automated testing gates validate core engine logic and non-functional quality scenarios:
- High-Latency Concurrency Test (NFR-01): Simulates network latency between the application server and database to confirm TrackingLog records the exact SQL commit timestamp rather than application-layer execution time.
- Credential Mismatch Security Test (NFR-02): Pairs valid Reference Numbers with invalid emails and vice versa to verify HTTP 403 Forbidden access denials.
- Cascade-Delete Purge Test (NFR-02): Deletes a parent Application record and verifies automatic nullification and removal of all linked Document records.
- Payload Boundary Test (NFR-03): Submits files exceeding 5MB to verify rejection at Document.validateSize() before any database execution occurs.

# DEVELOPMENT METHODOLOGY AND PROJECT ROLES

Built using a Hybrid (Water-Scrum-Fall) lifecycle that combines an upfront locked database and compliance schema with iterative Scrum sprints for card flows and automated telemetry governance:
- Project Manager: Oversees the hybrid lifecycle timeline, stakeholder alignment, and delivery constraints.
- System Analyst: Defines the upfront relational schema, system architecture, and municipal health policy rules.
- Lead Programmer: Executes repository initialization, card application flows, dynamic scheduling logic, and database triggers.
- Quality Assurance (QA): Validates exception-handling workflows, verifies audit log timestamps, and enforces compliance through automated testing gates.

Developed for CSPC-101: Software Engineering 1 at the College of Information and Computing Sciences, Zamboanga Peninsula Polytechnic State University, by Group 3B_Digital-Circuit.
