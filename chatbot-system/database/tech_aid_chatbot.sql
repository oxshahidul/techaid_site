CREATE DATABASE IF NOT EXISTS tech_aid_chatbot
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE tech_aid_chatbot;

CREATE TABLE IF NOT EXISTS admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(100) NOT NULL UNIQUE,
  email VARCHAR(191) DEFAULT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role VARCHAR(50) NOT NULL DEFAULT 'admin',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(120) NOT NULL UNIQUE,
  name VARCHAR(191) NOT NULL,
  short_description TEXT NOT NULL,
  detailed_description MEDIUMTEXT NOT NULL,
  benefits TEXT DEFAULT NULL,
  target_customer VARCHAR(255) DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS service_faqs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  service_id INT UNSIGNED DEFAULT NULL,
  question VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_faq_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS knowledge_base (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(191) NOT NULL,
  category VARCHAR(100) NOT NULL DEFAULT 'General',
  content MEDIUMTEXT NOT NULL,
  is_published TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chatbot_settings (
  setting_key VARCHAR(120) PRIMARY KEY,
  setting_value MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_sessions (
  id VARCHAR(64) PRIMARY KEY,
  visitor_ip VARCHAR(45) DEFAULT NULL,
  language VARCHAR(20) NOT NULL DEFAULT 'auto',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  last_active_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS chat_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id VARCHAR(64) NOT NULL,
  sender ENUM('user', 'assistant', 'system') NOT NULL,
  message MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_session_created (session_id, created_at),
  CONSTRAINT fk_msg_session FOREIGN KEY (session_id) REFERENCES chat_sessions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customer_leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id VARCHAR(64) DEFAULT NULL,
  full_name VARCHAR(150) NOT NULL,
  company_name VARCHAR(150) DEFAULT NULL,
  phone VARCHAR(50) NOT NULL,
  email VARCHAR(191) DEFAULT NULL,
  required_service VARCHAR(191) DEFAULT NULL,
  location VARCHAR(191) DEFAULT NULL,
  computers_count VARCHAR(50) DEFAULT NULL,
  preferred_contact VARCHAR(50) DEFAULT 'Phone',
  message TEXT DEFAULT NULL,
  status ENUM('New', 'Contacted', 'In Progress', 'Quotation Sent', 'Converted', 'Closed') NOT NULL DEFAULT 'New',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_lead_status (status),
  INDEX idx_lead_service (required_service)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lead_notes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  note TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_note_lead FOREIGN KEY (lead_id) REFERENCES customer_leads(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS quotation_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reference_no VARCHAR(40) NOT NULL UNIQUE,
  lead_id INT UNSIGNED DEFAULT NULL,
  service_name VARCHAR(191) NOT NULL,
  requirements TEXT NOT NULL,
  status VARCHAR(40) NOT NULL DEFAULT 'Pending',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_quote_lead FOREIGN KEY (lead_id) REFERENCES customer_leads(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS api_usage_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  session_id VARCHAR(64) DEFAULT NULL,
  model VARCHAR(100) NOT NULL,
  status_code INT NOT NULL DEFAULT 200,
  prompt_tokens INT UNSIGNED DEFAULT 0,
  response_tokens INT UNSIGNED DEFAULT 0,
  error_message VARCHAR(255) DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Seed default admin (password: admin123 - change immediately after login)
INSERT IGNORE INTO admins (username, email, password_hash, role) VALUES
('admin', 'contact24.techaid@gmail.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin');

-- Seed verified TechAid Technology services
INSERT IGNORE INTO services (slug, name, short_description, detailed_description, benefits, target_customer) VALUES
('it-support-amc', 'IT Support & AMC', 'Monthly IT support, Annual Maintenance Contracts (AMC), remote & on-site troubleshooting.', 'Comprehensive IT support including remote technical support, on-site technical support, computer & laptop troubleshooting, hardware/software maintenance, printer & peripheral support, and office IT maintenance.', 'Predictable IT operations, fast troubleshooting, reduced downtime', 'Startups, SMEs, Corporate Offices'),
('networking-infrastructure', 'Networking & Infrastructure', 'LAN/WAN setup, router & switch configuration, firewall, Wi-Fi, VLAN, and VPN.', 'End-to-end office network infrastructure including LAN/WAN setup, router & switch configuration, firewall configuration, enterprise Wi-Fi solutions, VLAN & network segmentation, VPN configuration, and network troubleshooting.', 'Secure, stable, and high-speed office connectivity', 'SMEs, Corporate Offices, Enterprises'),
('server-virtualization', 'Server & Virtualization', 'Windows/Linux Server, Active Directory, DNS/DHCP, Proxmox & VMware virtualization.', 'Server installation, configuration, and monitoring for Windows Server, Linux Server, Active Directory, DNS & DHCP, plus Proxmox and VMware virtualization and infrastructure maintenance.', 'Centralized control, high availability, efficient resource usage', 'Corporate Offices, Enterprises'),
('software-erp-development', 'Software & ERP Development', 'Custom business software, Inventory, Accounting, HRM, Sales, Billing & ERP.', 'Custom web and desktop applications tailored to business workflows including Inventory Management, Accounting Management, HRM, Sales Management, Billing Systems, and full ERP solutions.', 'Streamlined operations, accurate reporting, custom fit', 'SMEs, Retail, Corporate Offices'),
('cctv-access-control', 'CCTV & Access Control', 'IP CCTV installation, surveillance systems, biometric access control & attendance.', 'Professional IP CCTV camera installation, surveillance systems, biometric access control systems, attendance systems, and ongoing maintenance.', '24/7 physical security and automated attendance tracking', 'Offices, Factories, Warehouses, Homes'),
('backup-disaster-recovery', 'Backup & Disaster Recovery', 'Data backup solutions, server backup, disaster recovery planning & business continuity.', 'Automated data and server backup solutions, disaster recovery planning, data protection, and business continuity solutions.', 'Protection against data loss and rapid recovery', 'SMEs, Corporate Offices, Enterprises'),
('business-process-automation', 'Business Process Automation', 'Workflow automation, business operations automation & repetitive task automation.', 'Custom automation solutions to eliminate repetitive manual tasks and streamline business operations.', 'Higher productivity and fewer manual errors', 'Startups, SMEs, Enterprises');

-- Seed default FAQs
INSERT IGNORE INTO service_faqs (service_id, question, answer) VALUES
(1, 'What is included in your AMC plan?', 'Our Annual Maintenance Contracts (AMC) cover regular preventive maintenance, remote and on-site troubleshooting, hardware/software support, and printer/peripheral maintenance.'),
(2, 'Do you provide both wired and Wi-Fi office networking?', 'Yes, we design and configure complete LAN/WAN, enterprise Wi-Fi, VLAN segmentation, firewalls, and VPNs.'),
(4, 'Can you build custom ERP or billing software?', 'Yes, we develop custom Inventory, Accounting, HRM, Sales, Billing, and ERP solutions tailored to your workflow.');

-- Seed default chatbot settings
INSERT IGNORE INTO chatbot_settings (setting_key, setting_value) VALUES
('chatbot_enabled', '1'),
('gemini_model', 'gemini-2.5-flash'),
('welcome_en', 'Hello! Welcome to TechAid Technology. I''m your AI assistant. How can I help you with your IT requirements today?'),
('welcome_bn', 'স্বাগতম TechAid Technology-তে! আমি আপনার AI Assistant। আপনার IT সংক্রান্ত কোন বিষয়ে সাহায্য করতে পারি?');
