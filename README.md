# ResumeLens AI - Resume & Job Matching Platform

HTML + CSS + vanilla JS (VS Code Live Server) · PHP + MySQL (XAMPP) · Python (Flask service, models trained in Google Colab) · Gemini API

```
resumelens/
  index.html login.html signup.html dashboard.html jobs.html profile.html
  css/style.css        js/app.js
  php/    config.php db.php auth.php jobs.php profile.php analysis.php gemini.php
  python/ resume_utils.py service.py requirements.txt
  colab/  ResumeLens_Training.ipynb  (same code as ResumeLens_Training.py)
  models/ <- put classifier.pkl, regressor.pkl, tfidf.pkl here
  sql/resumelens.sql
  test_resumes/  1_good / 2_average / 3_poor  (.pdf and .txt)
```

## 1. Database (XAMPP)
1. Install XAMPP, open the control panel, start **Apache** and **MySQL**.
2. Open http://localhost/phpmyadmin → **Import** → choose `sql/resumelens.sql` → Go.
   This creates the `resumelens` database, 5 tables and the 12 seeded roles.
3. If your MySQL root user has a password, set it in `php/config.php` (`db_pass`).

## 2. Put the project where Apache can see the PHP
Copy the whole folder to `C:\xampp\htdocs\resumelens` (the folder name must be `resumelens`).
Check: http://localhost/resumelens/php/auth.php?action=me should show `{"ok":true,"user":null}`.

## 3. Gemini API key
Get a free key at https://aistudio.google.com/apikey, then open `php/config.php` and put it between the quotes after `?:` (it is empty by default):

```php
'gemini_api_key' => getenv('GEMINI_API_KEY') ?: 'AIza...your key here...',
```
The key stays on the server (never sent to the browser). No key? The app still works: feedback switches to the built-in rule-based engine and the result shows a "Rule-based feedback" tag.
If Google retires the model, change `gemini_model` in the same file. If curl reports an SSL error on Windows, keep `curl_verify_ssl` as `false`.

## 4. Train the models in Colab
1. Open https://colab.research.google.com → File → Upload notebook → `colab/ResumeLens_Training.ipynb`.
2. Run the cells top to bottom. In Step 2 upload `python/resume_utils.py`. Training takes about 5-10 minutes.
3. Step 1 prints your Colab scikit-learn version. Install the **same** version locally (step 5), or the `.pkl` files may fail to load.
4. The last cell downloads `models.zip`. Unzip `classifier.pkl`, `regressor.pkl`, `tfidf.pkl` into `resumelens/models/`.

The dataset is synthetic (12 roles x 850 resumes), so the printed metrics show the pipeline works, not accuracy on real resumes. In my test run: classifier ~93% accuracy / ~0.93 macro-F1, regressor R² ~0.97 / MAE ~3.3.

## 5. Run the Python service
```
cd resumelens
python -m venv venv && venv\Scripts\activate
pip install -r python/requirements.txt
pip install scikit-learn==<version Colab printed>
python python/service.py
```
Open http://127.0.0.1:5000/health: `models` should list classifier, regressor, tfidf. Without the `.pkl` files the service still parses and scores; only the ML role and quality fields are empty.

## 6. Run the frontend
In VS Code open the `resumelens` folder, install **Live Server**, right-click `index.html` → **Open with Live Server**.
Use the **same host name** for the page and PHP: if the page opens at `http://127.0.0.1:5500`, the app calls `http://127.0.0.1/resumelens/php` (so session cookies work). The host is detected automatically.

## How scoring works
`Score = 0.40·Skill + 0.25·Cosine(TF-IDF resume vs job description) + 0.20·Experience + 0.15·Education`

| Part | How it is computed | Shown "why" |
|---|---|---|
| Skill (40%) | required skills found / required skills (aliases like `reactjs` count) | which skills matched and which are missing |
| Similarity (25%) | TF-IDF cosine, 0.60 or more = 100 | the cosine value and how to raise it |
| Experience (20%) | detected years / job minimum, capped at 100 | detected vs required years |
| Education (15%) | diploma 55, bachelor 80, master 95, PhD 100, none 30 | detected qualification |

Separately, the ML classifier gives the closest role and the regressor a 0-100 resume quality score. Gemini returns the AI match, missing skills with High/Medium/Low priority, top 5 roles, improvements, missing keywords, ATS check and a 30-60-90 roadmap.

## Test resumes (target role: Frontend Developer)
| File | Result in my test (Python service) |
|---|---|
| `1_good_frontend_resume.pdf` | match 97, all 10 skills, ML role Frontend Developer |
| `2_average_frontend_resume.pdf` | match 67, 5 skills missing (typescript, next.js, tailwind css, responsive design, accessibility) |
| `3_poor_frontend_resume.pdf` | match 4, 0 skills, ML role wrongly HR Manager at low confidence |

Upload each one with the Frontend Developer role selected. Scores can shift by a few points with your own trained models.

## Troubleshooting
- **"Cannot reach the PHP server"**: Apache not running, or the folder is not `htdocs/resumelens`.
- **Redirected to login repeatedly**: page and PHP host differ (`localhost` vs `127.0.0.1`), or the origin is missing from `allowed_origins` in `config.php`.
- **Python service offline**: the dashboard falls back to the browser PDF reader and rule-based scoring.
- **Scanned (image) PDFs** have no text; paste the text instead.
- **Not tested by me**: the PHP files and the pages in a real browser (no PHP in my sandbox). Report any error text and I will fix it.
