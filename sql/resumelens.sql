-- ResumeLens AI : schema + seed data
-- Import with phpMyAdmin (Import tab) or:  mysql -u root < sql/resumelens.sql

CREATE DATABASE IF NOT EXISTS resumelens CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE resumelens;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS analyses;
DROP TABLE IF EXISTS resumes;
DROP TABLE IF EXISTS candidates;
DROP TABLE IF EXISTS jobs;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(100) NOT NULL,
  email       VARCHAR(150) NOT NULL UNIQUE,
  pass_hash   VARCHAR(255) NOT NULL,
  created_at  TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE candidates (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  user_id    INT NOT NULL UNIQUE,
  phone      VARCHAR(30)  DEFAULT '',
  education  VARCHAR(150) DEFAULT '',
  exp_years  FLOAT DEFAULT 0,
  skills     JSON,
  CONSTRAINT fk_cand_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE resumes (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  file_name   VARCHAR(255) NOT NULL,
  raw_text    LONGTEXT NOT NULL,
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_res_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE jobs (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  title           VARCHAR(120) NOT NULL,
  required_skills JSON NOT NULL,
  min_exp         FLOAT DEFAULT 0,
  description     TEXT
) ENGINE=InnoDB;

CREATE TABLE analyses (
  id             INT AUTO_INCREMENT PRIMARY KEY,
  user_id        INT NOT NULL,
  resume_id      INT NOT NULL,
  job_id         INT NOT NULL,
  score          INT NOT NULL,
  breakdown      JSON,
  missing_skills JSON,
  feedback       JSON,
  created_at     TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_an_user   FOREIGN KEY (user_id)   REFERENCES users(id)   ON DELETE CASCADE,
  CONSTRAINT fk_an_resume FOREIGN KEY (resume_id) REFERENCES resumes(id) ON DELETE CASCADE,
  CONSTRAINT fk_an_job    FOREIGN KEY (job_id)    REFERENCES jobs(id)    ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE INDEX idx_an_user ON analyses(user_id, created_at);

-- 12 roles with 2025-26 skill sets (lower-case so matching is consistent with python/resume_utils.py)
INSERT INTO jobs (title, required_skills, min_exp, description) VALUES
('Frontend Developer',
 '["html","css","javascript","typescript","react","next.js","tailwind css","git","responsive design","accessibility"]', 2,
 'Build fast, accessible interfaces with React and Next.js. You will turn designs into responsive TypeScript components, work with REST APIs and keep Core Web Vitals healthy.'),
('Backend Developer',
 '["python","node.js","sql","postgresql","rest api","docker","redis","microservices","git","aws"]', 2,
 'Design and ship scalable REST services and microservices. You will model data in PostgreSQL, cache with Redis, containerise with Docker and deploy on AWS.'),
('Full Stack Developer',
 '["javascript","typescript","react","node.js","express","mongodb","postgresql","docker","rest api","git"]', 2,
 'Own features end to end: React and TypeScript on the front, Node.js and Express APIs on the back, with MongoDB or PostgreSQL storage and Docker-based delivery.'),
('Data Analyst',
 '["sql","excel","power bi","tableau","python","pandas","data visualization","statistics","etl","google analytics"]', 1,
 'Turn business questions into dashboards and insights. You will query data with SQL, clean it with pandas, build Power BI or Tableau reports and track product metrics in Google Analytics.'),
('Data Scientist',
 '["python","pandas","numpy","scikit-learn","statistics","machine learning","sql","deep learning","feature engineering","data visualization"]', 2,
 'Build predictive models from messy data. You will engineer features, train and validate machine learning and deep learning models and explain results to stakeholders.'),
('ML Engineer',
 '["python","pytorch","tensorflow","mlops","docker","kubernetes","deep learning","llm","model deployment","aws"]', 3,
 'Take models from notebook to production. You will fine-tune and serve LLMs and deep learning models, automate pipelines with MLOps tooling and run them on Kubernetes and AWS.'),
('UI/UX Designer',
 '["figma","user research","wireframing","prototyping","design systems","usability testing","information architecture","accessibility","interaction design","visual design"]', 2,
 'Design intuitive product experiences. You will run user research, wireframe and prototype in Figma, maintain a design system and validate flows through usability testing.'),
('DevOps Engineer',
 '["docker","kubernetes","terraform","aws","ci/cd","linux","github actions","ansible","prometheus","grafana"]', 3,
 'Automate build, release and infrastructure. You will manage Kubernetes clusters, write Terraform and Ansible, build CI/CD in GitHub Actions and monitor with Prometheus and Grafana.'),
('QA Engineer',
 '["selenium","cypress","playwright","test automation","api testing","postman","jira","manual testing","sql","ci/cd"]', 2,
 'Protect release quality. You will design test plans, automate UI tests with Playwright, Cypress or Selenium, test APIs in Postman and wire suites into CI/CD.'),
('Product Manager',
 '["product roadmap","agile","scrum","user stories","jira","stakeholder management","a/b testing","market research","prioritization","product analytics"]', 3,
 'Define what gets built and why. You will own the roadmap, write user stories, prioritise the backlog with engineering and design and measure impact through product analytics and experiments.'),
('HR Manager',
 '["recruitment","talent acquisition","onboarding","employee engagement","performance management","hris","payroll","labor law","compensation and benefits","interviewing"]', 3,
 'Run the employee lifecycle. You will hire through structured interviewing, onboard new joiners, manage performance cycles, payroll and benefits in an HRIS and keep the company compliant with labor law.'),
('Marketing Manager',
 '["seo","google analytics","content marketing","social media marketing","email marketing","google ads","meta ads","copywriting","marketing automation","hubspot"]', 3,
 'Grow qualified pipeline. You will plan SEO and content, run Google and Meta ad campaigns, automate email journeys in HubSpot and report performance in Google Analytics.');
