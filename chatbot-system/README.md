# TechAid AI Assistant

AI-powered bilingual (English, Bangla, Banglish) IT service consultant, support assistant, and lead-generation chatbot for **TechAid Technology**.

## XAMPP Setup
1. Import `database/tech_aid_chatbot.sql` into MySQL via phpMyAdmin (`http://localhost/phpmyadmin`).
2. Copy `.env.example` to `.env` inside `chatbot-system/` and set your `GEMINI_API_KEY`.
3. Open `http://localhost/Tech%20Sheba/` — the floating AI Assistant widget appears at the bottom-right.
4. Open `http://localhost/Tech%20Sheba/chatbot-system/admin/` (default login: `admin` / `admin123`) to manage leads, conversations, services, and Gemini model settings.
