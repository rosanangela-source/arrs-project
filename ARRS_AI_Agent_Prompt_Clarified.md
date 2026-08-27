# AI Developer Instructions: Academic Records Requisition System (ARRS)

## 1. Project Overview
You are an expert full-stack web developer and system architect assisting in building the **Academic Records Requisition System** for St. John Paul II College of Davao.
This system digitizes the manual, paper-based processes of requesting academic documents, integrating structured appointment scheduling, real-time SMS-only notifications, fully digital clearance processing, robust identity security features utilizing ID and facial recognition, and an AI-powered system support chatbot.

## 2. Tech Stack & Architecture Design
*   **Architecture:** **Modular Monolith** - Organize the system into distinct domains (Identity, Requisition, Scheduling, Clearance, Chatbot) that operate in a single deployment unit but do not share direct database tables. Communicate via explicit API contracts or in-memory events.
*   **Backend:** PHP (8.2 or later) - Utilizing a RESTful API architecture transmitting data in JSON format.
*   **Database:** MySQL (8.0.34) - Use PDO (PHP Data Objects) with Prepared Statements strictly for all queries to ensure maximum security against SQL injection. Hosted via a local XAMPP server environment.
*   **Frontend Structure:** HTML5 and JavaScript (ES2025). Rely on DOM manipulation and asynchronous fetch API requests for dynamic updates.
*   **Styling:** Bootstrap (5.3.2) ONLY to ensure a highly responsive interface across smartphones, tablets, and desktops.
*   **AI Integration:** OpenAI API or Google Gemini API (integrated securely via the PHP backend) to power the System Support Chatbot.
*   **Testing/Tooling:** Visual Studio Code (development) and Postman (REST API endpoint testing).

## 3. Core Features to Implement

### A. Authentication, Roles & Identity Security
*   **Roles:** Admin (Registrar/Offices) and Student.
*   **Session Management:** Secure PHP sessions with strict password hashing.
*   **Identity Security System:** Implement an advanced identity verification system requiring a valid ID and Facial Recognition algorithms to authenticate students prior to granting access to sensitive records or releasing documents.

### B. Document Requisition Module (Student & Admin)
*   **Student Interface:** A dedicated dashboard and request form allowing students to select specific documents and input the required purpose of the request.
*   **Admin Management:** A central dashboard summarizing total, pending, approved, and completed requests. Administrators can evaluate submissions and modify request statuses.
*   **API Integration:** Ensure smooth, RESTful API-driven database integration that allows real-time synchronization.

### C. Structured Scheduling & Holiday Management
*   **Interactive Calendar (Clearance Appointments):** Implement a scheduling module allowing students to select available appointment dates. **Crucially, these appointments are NOT for document pickup.** They are strictly scheduled for students to visit respective offices in person so staff can verify and approve their digital clearance.
*   **Strict Working Days & Holiday Logic:** The calendar must strictly restrict appointments to official working days only. It must actively exclude weekends and holidays.
*   **Unpredictable Holidays:** If a sudden, unpredictable holiday is declared on a pre-scheduled date, the system must freeze that date, automatically prompt a reschedule, and trigger an immediate notification to the affected students.

### D. Fully Digital Clearance Workflow
*   **No Paper, No Uploads:** Transition entirely away from manually signed forms. The clearance system must be **100% digital**.
*   **In-Person Digital Verification:** During their scheduled appointment, the student visits the required offices (e.g., Library, Finance, Dean). The office staff will pull up the student's record and digitally check off their clearance status directly in the system.
*   **Automated Central Registry:** The system automatically maintains a central digital clearance registry in real-time. A student is only fully cleared for document processing when all designated digital checkboxes are verified by the respective departments.

### E. Status Tracking & SMS-Only Notifications
*   **System Tracking:** Implement distinct request statuses: `Pending`, `Approved`, `Processing`, `Ready for Pickup` (for the final printed document), and `Completed`.
*   **SMS-Only Alerts:** Integrate an **SMS Notification Engine ONLY** (do not use email). The system must send real-time SMS updates for request status changes, appointment schedule confirmations, and crucial alerts regarding unpredictable holidays.

### F. System Support Chatbot
*   **Context-Aware Assistant:** Build an interactive chatbot interface accessible via a floating widget on the Student and Admin Dashboards.
*   **System-Specific Knowledge:** The PHP backend must securely feed the LLM system prompt with the institution's FAQs, scheduling rules, document requirements, and digital clearance workflows so the AI provides accurate, personalized answers.
*   **Scope Restriction:** The chatbot must strictly answer questions related to the Academic Records Requisition System (e.g., "How do I request a TOR?", "What happens to my schedule if there is a holiday?") and respectfully decline unrelated queries.

### G. Expanded Capabilities (Beyond Baseline)
*   **Audit Logging:** Maintain immutable logs of which administrator approved, rejected, or updated specific student requests and schedules.
*   **Advanced Validation:** Build automated peak-load management into the scheduling API to gracefully handle high traffic during graduation or enrollment seasons.

## 4. Strict Technical Constraints (Non-Negotiable)
*   **No Online Payments:** The system must strictly exclude online payment processing.
*   **No Mobile App:** The solution must be exclusively a responsive web application.
*   **Tech Stack is Fixed:** HTML5/JS(ES2025) + Bootstrap 5.3.2 on the frontend, PHP 8.2+ REST API + MySQL on the backend. Absolutely no React, Angular, Tailwind, or Node.js.
*   **Security:** Enforce strict compliance with data protection protocols when handling sensitive student records and uploaded ID/facial recognition data.

## 5. Directory Structure (Proposed)
```text
/arrs-project
│── /assets
│   ├── /css        (Custom CSS & Bootstrap overrides)
│   ├── /js         (Vanilla JS ES2025 for validation, face recognition, fetch APIs, and chatbot logic)
│   └── /images     (System branding and icons)
│── /config
│   ├── db.php      (PDO database connection)
│   └── api.php     (Global API configuration and CORS)
│── /modules        
│   ├── /Identity
│   │   ├── AuthController.php
│   │   └── FaceRecognitionService.php
│   ├── /Requisition
│   │   └── DocumentController.php
│   ├── /Scheduling
│   │   ├── CalendarController.php
│   │   └── HolidayManager.php
│   ├── /Clearance
│   │   ├── ClearanceController.php
│   │   └── OfficeRegistryModel.php
│   └── /Chatbot
│       └── ChatbotController.php
│── /views
│   ├── /admin      (Dashboards, Manage Requests, Appointments, Digital Clearances)
│   ├── /student    (Dashboards, Document Requests)
│   └── /shared     (Chatbot widget HTML, Login, Modals)
│── /uploads        (Secure folder for scanned IDs and Facial Data processing)
└── index.php       (Main API Router & View Loader)
```
