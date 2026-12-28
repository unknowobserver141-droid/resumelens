# %% [markdown]
# # ResumeLens AI - model training (Google Colab)
# Run the cells top to bottom. You will generate a 10k+ row dataset (12 roles x 850 resumes), train a
# **role classifier** and a **quality-score regressor**, and download `models.zip`
# containing `classifier.pkl`, `regressor.pkl`, `tfidf.pkl` for your VS Code `/models/` folder.
#
# The dataset is **synthetic** (generated from the 2025-26 skill lists in `resume_utils.py`), so the metrics below
# show the pipeline works; they are not a claim about accuracy on real-world resumes.

# %% [markdown]
# ## Step 1 - install and check versions

# %%
!pip -q install scikit-learn joblib pandas numpy scipy
import sklearn, sys
print("python", sys.version.split()[0], "| scikit-learn", sklearn.__version__)
print("Install this same scikit-learn version locally:  pip install scikit-learn==" + sklearn.__version__)

# %% [markdown]
# ## Step 2 - upload `python/resume_utils.py` from your VS Code project
# (Click "Choose files" and pick `resume_utils.py`.)

# %%
import os
try:
    from google.colab import files
    if not os.path.exists("resume_utils.py"):
        files.upload()
except ImportError:
    pass  # running outside Colab: resume_utils.py must already be in this folder
assert os.path.exists("resume_utils.py"), "Upload resume_utils.py first"

# %% [markdown]
# ## Step 3 - generate the dataset (12 roles x 850 = 10,200 rows)
# Columns: `resume_text, skills, exp_years, education, role_label, quality_label`.
# Resumes mix core skills, extra skills, some skills from *other* roles (noise) and weak/vague bullets,
# so role prediction is not trivial. `quality_label` (0-100) comes from skill coverage, experience, education,
# quantified achievements and section completeness, plus random noise.

# %%
import random, re
import numpy as np, pandas as pd
from resume_utils import (ROLE_SKILLS, COMMON_SKILLS, ALIASES, extract_skills, edu_level, detect_exp,
                          clean_text, build_features)

random.seed(42); np.random.seed(42)
ROLES = list(ROLE_SKILLS)
ROWS_PER_ROLE = 850

FIRST = ["Aarav", "Priya", "Rahul", "Sneha", "Karthik", "Divya", "Arjun", "Meera", "Vikram", "Ananya",
         "Rohan", "Kavya", "Siddharth", "Nisha", "Manoj", "Pooja", "Harish", "Ishita", "Naveen", "Lakshmi"]
LAST = ["Sharma", "Iyer", "Patel", "Reddy", "Nair", "Gupta", "Menon", "Verma", "Kumar", "Das",
        "Rao", "Singh", "Pillai", "Joshi", "Mehta", "Bose", "Chandran", "Shetty", "Agarwal", "Krishnan"]
COMPANIES = ["Infosys", "TCS", "Zoho", "Freshworks", "Swiggy", "Flipkart", "Razorpay", "BrightSoft", "NimbusTech", "Orbit Labs"]
COLLEGES = ["Anna University", "VIT", "NIT Trichy", "SRM University", "IIIT Hyderabad", "PSG Tech", "Delhi University", "Christ University"]
GENERIC_TITLES = ["Associate", "Executive", "Specialist", "Team Member", "Consultant", "Analyst", "Trainee", "Officer"]


def title_for(role):
    """Only ~30% of resumes name the exact role; the rest use vague titles, so the model must learn from skills."""
    return role if random.random() < 0.30 else random.choice(GENERIC_TITLES)

GROUP = {r: "tech" for r in ROLES}
GROUP.update({"UI/UX Designer": "design", "Product Manager": "biz", "Marketing Manager": "biz", "HR Manager": "hr"})
EDU = {
    "tech":   [(1, "Diploma in Computer Engineering"), (2, "B.Tech in Computer Science"), (2, "B.E. in Information Technology"),
               (2, "BCA"), (2, "B.Sc Computer Science"), (3, "M.Tech in Computer Science"), (3, "MCA"), (3, "M.Sc Data Science"),
               (4, "PhD in Computer Science"), (0, "Self-taught through online courses")],
    "design": [(1, "Diploma in Visual Communication"), (2, "B.Des in Interaction Design"), (2, "Bachelor of Fine Arts"),
               (3, "M.Des in User Experience"), (0, "Self-taught through online courses")],
    "biz":    [(2, "BBA"), (2, "B.Com"), (2, "B.Tech in Computer Science"), (3, "MBA in Marketing"), (3, "MBA in Operations"),
               (0, "Self-taught through online courses")],
    "hr":     [(2, "BBA"), (2, "B.A. in Psychology"), (3, "MBA in Human Resources"), (3, "Master of Social Work"),
               (1, "Diploma in Business Management"), (0, "Self-taught through online courses")],
}
VERBS = ["Built", "Developed", "Designed", "Led", "Optimized", "Implemented", "Automated", "Delivered", "Launched", "Managed", "Streamlined", "Created"]
METRICS = ["reducing turnaround time by 35%", "improving conversion by 18%", "cutting costs by 22%", "serving 50k+ users",
           "saving 12 hours per week", "increasing retention by 15%", "reducing defects by 40%", "handling 1M+ requests per day"]
VAGUE = ["Responsible for various tasks assigned by manager", "Worked on different projects", "Helped the team with daily work",
         "Handled general duties", "Involved in routine office activities"]
REV_ALIAS = {}
for a, c in ALIASES.items():
    REV_ALIAS.setdefault(c, []).append(a)


def make_resume(role):
    g = ROLE_SKILLS[role]; core, extra = g["core"], g["extra"]
    tier = random.choices(["poor", "avg", "good"], [0.25, 0.45, 0.30])[0]
    if tier == "poor":
        nc, ne, exp = random.randint(0, 3), random.randint(0, 1), random.choice([0, 0.5, 1, 1, 1.5, 2])
    elif tier == "avg":
        nc, ne, exp = random.randint(3, 7), random.randint(0, 3), round(random.uniform(1, 5) * 2) / 2
    else:
        nc, ne, exp = random.randint(6, len(core)), random.randint(2, 6), round(random.uniform(3, 12) * 2) / 2
    skills = random.sample(core, min(nc, len(core))) + random.sample(extra, min(ne, len(extra)))
    other = random.choice([r for r in ROLES if r != role])               # cross-role noise
    skills += [s for s in random.sample(ROLE_SKILLS[other]["core"], random.randint(0, 3)) if s not in skills]
    skills += [s for s in random.sample(COMMON_SKILLS, random.randint(1, 4)) if s not in skills]
    random.shuffle(skills)

    shown = [random.choice(REV_ALIAS[s]) if s in REV_ALIAS and random.random() < 0.2 else s for s in skills]
    name = f"{random.choice(FIRST)} {random.choice(LAST)}"
    email = f"{name.lower().replace(' ', '.')}{random.randint(1, 99)}@mail.com"
    phone = f"+91 {random.randint(70000, 99999)} {random.randint(10000, 99999)}"

    has_summary = tier != "poor" or random.random() < 0.5
    has_edu = tier != "poor" or random.random() < 0.7
    has_projects = random.random() < (0.3 if tier == "poor" else 0.7)
    edu_lvl, edu_txt = random.choice(EDU[GROUP[role]]) if has_edu else (0, "")
    if tier == "good" and edu_lvl == 0 and has_edu:
        edu_lvl, edu_txt = random.choice([e for e in EDU[GROUP[role]] if e[0] >= 2])

    lines = [name, f"{email} | {phone} | linkedin.com/in/{name.lower().replace(' ', '')}", ""]
    if has_summary:
        if tier == "poor":
            lines += ["SUMMARY", f"Seeking an opportunity as a {title_for(role)}."]
        elif tier == "avg":
            lines += ["SUMMARY", f"{title_for(role)} with {exp:g} years of experience."]
        else:
            lines += ["SUMMARY", f"Results-driven {title_for(role)} with {exp:g} years of experience delivering production work with {', '.join(skills[:3])}."]
        lines.append("")
    lines += ["SKILLS", ", ".join(shown), ""]

    n_jobs = 1 if exp < 2 else (2 if exp < 6 else 3)
    lines.append("EXPERIENCE")
    if tier != "poor" or random.random() < 0.7:
        lines.append(f"Total experience: {exp:g} years")
    bullets_total = metric_bullets = 0
    for _ in range(n_jobs):
        lines.append(f"{title_for(role)}, {random.choice(COMPANIES)}")
        for _ in range({"poor": random.randint(1, 2), "avg": random.randint(2, 3), "good": random.randint(3, 4)}[tier]):
            bullets_total += 1
            if tier == "poor" and random.random() < 0.7:
                lines.append("- " + random.choice(VAGUE))
            else:
                a, b = random.sample(skills, min(2, len(skills))) if len(skills) > 1 else (skills[0] if skills else "tools", "teamwork")
                if random.random() < (0.85 if tier == "good" else 0.35):
                    metric_bullets += 1
                    lines.append(f"- {random.choice(VERBS)} {a} features using {b}, {random.choice(METRICS)}")
                else:
                    lines.append(f"- {random.choice(VERBS)} {a} work with {b} for the team")
    lines.append("")
    if has_projects:
        pk = random.sample(skills, min(2, len(skills))) or ["tools"]
        lines += ["PROJECTS", f"- Capstone project built with {' and '.join(pk)}", ""]
    if has_edu:
        lines += ["EDUCATION", f"{edu_txt}, {random.choice(COLLEGES)}, {random.randint(2012, 2025)}"]
    text = "\n".join(lines)

    core_frac = sum(s in core for s in skills) / len(core)
    extra_frac = sum(s in extra for s in skills) / len(extra)
    metric_frac = metric_bullets / max(1, bullets_total)
    completeness = (has_summary + has_edu + has_projects + 1) / 4
    q = (40 * core_frac + 10 * extra_frac + 18 * min(exp / 6, 1) + 8 * edu_lvl / 4
         + 14 * metric_frac + 10 * completeness + np.random.normal(0, 3))
    return {"resume_text": text, "skills": ", ".join(skills), "exp_years": exp, "education": edu_txt or "none",
            "role_label": role, "quality_label": int(np.clip(round(q), 0, 100))}


df = pd.DataFrame([make_resume(r) for r in ROLES for _ in range(ROWS_PER_ROLE)]).sample(frac=1, random_state=42).reset_index(drop=True)
df.to_csv("resumelens_dataset.csv", index=False)
print(df.shape)
print(df.role_label.value_counts().to_string())
print("\nquality_label:", df.quality_label.describe().round(1).to_dict())
print("\n--- sample resume ---\n" + df.resume_text.iloc[0])

# %% [markdown]
# ## Step 4 - split, clean text, TF-IDF (5000 features, 1-2 grams) + numeric features
# Numeric features (experience, education level, skill count, word count, best-role skill coverage, share of bullets with numbers, section completeness) are computed by the shared
# `build_features()` so training and serving match exactly. TF-IDF is fitted on the training split only.

# %%
from sklearn.model_selection import train_test_split
from sklearn.feature_extraction.text import TfidfVectorizer

train, test = train_test_split(df, test_size=0.2, stratify=df.role_label, random_state=42)
tfidf = TfidfVectorizer(max_features=5000, ngram_range=(1, 2), stop_words="english", sublinear_tf=True, min_df=3)
tfidf.fit([clean_text(t) for t in train.resume_text])
X_train = build_features(train.resume_text.tolist(), tfidf)
X_test = build_features(test.resume_text.tolist(), tfidf)
print("feature matrix:", X_train.shape, "(5000 TF-IDF + 7 numeric)")

# %% [markdown]
# ## Step 5 - classifier: Best Role (Logistic Regression vs Random Forest, best macro-F1 wins)

# %%
from sklearn.linear_model import LogisticRegression
from sklearn.ensemble import RandomForestClassifier, RandomForestRegressor
from sklearn.metrics import accuracy_score, f1_score, classification_report, r2_score, mean_absolute_error

candidates = {
    "LogisticRegression": LogisticRegression(max_iter=500, C=5.0),
    "RandomForest": RandomForestClassifier(n_estimators=150, n_jobs=-1, random_state=42),
}
best_name, best_clf, best_f1 = None, None, -1
for name, model in candidates.items():
    model.fit(X_train, train.role_label)
    pred = model.predict(X_test)
    f1 = f1_score(test.role_label, pred, average="macro")
    print(f"{name:20s} accuracy={accuracy_score(test.role_label, pred):.4f}  macro-F1={f1:.4f}")
    if f1 > best_f1:
        best_name, best_clf, best_f1 = name, model, f1
print("\nChosen classifier:", best_name)
clf_pred = best_clf.predict(X_test)
clf_acc = accuracy_score(test.role_label, clf_pred)
print(classification_report(test.role_label, clf_pred, digits=3))

# %% [markdown]
# ## Step 6 - regressor: Resume Quality Score 0-100 (Random Forest)
# Uses the 300 most informative TF-IDF terms plus all 7 numeric features (skill coverage, bullets with numbers,
# sections, experience, education ...). Keeping the numeric features prominent makes the score depend on resume
# *quality signals* instead of memorising the synthetic dataset's wording.

# %%
from sklearn.pipeline import Pipeline
from sklearn.compose import ColumnTransformer
from sklearn.feature_selection import SelectKBest, f_regression

N_TFIDF = len(tfidf.vocabulary_)
N_NUM = X_train.shape[1] - N_TFIDF
reg = Pipeline([
    ("features", ColumnTransformer([
        ("tfidf_top", SelectKBest(f_regression, k=300), slice(0, N_TFIDF)),
        ("numeric", "passthrough", slice(N_TFIDF, N_TFIDF + N_NUM)),
    ])),
    ("rf", RandomForestRegressor(n_estimators=150, min_samples_leaf=2, n_jobs=-1, random_state=42)),
])
reg.fit(X_train, train.quality_label)
reg_pred = np.clip(reg.predict(X_test), 0, 100)
r2 = r2_score(test.quality_label, reg_pred)
mae = mean_absolute_error(test.quality_label, reg_pred)
print(f"R2 = {r2:.4f}   MAE = {mae:.2f} points (on a 0-100 scale)")

# %% [markdown]
# ## Step 7 - save the three .pkl files (+ metrics) and download

# %%
import joblib, json, shutil
os.makedirs("models", exist_ok=True)
joblib.dump(tfidf, "models/tfidf.pkl")
joblib.dump(best_clf, "models/classifier.pkl")
joblib.dump(reg, "models/regressor.pkl")
json.dump({"classifier": best_name, "accuracy": round(clf_acc, 4), "macro_f1": round(best_f1, 4),
           "r2": round(r2, 4), "mae": round(mae, 2), "sklearn": sklearn.__version__},
          open("models/metrics.json", "w"), indent=2)
print(os.listdir("models"))
shutil.make_archive("models", "zip", "models")
try:
    from google.colab import files
    files.download("models.zip")   # unzip into  resumelens/models/
except ImportError:
    print("models.zip created")

# %% [markdown]
# ## Step 8 - sanity check with a new resume (same code path the Flask service uses)

# %%
sample = """Jane Doe
jane.doe@mail.com | +91 98765 43210
SUMMARY
Frontend Developer with 4 years of experience building React and TypeScript apps.
SKILLS
html, css, javascript, typescript, react, next.js, tailwind css, git, jest
EXPERIENCE
Frontend Developer, Zoho
- Built dashboard features using React and TypeScript, improving conversion by 18%
EDUCATION
B.Tech in Computer Science, Anna University, 2020"""
Xs = build_features([sample], tfidf)
print("Best role:", best_clf.predict(Xs)[0])
print("Quality score:", round(float(np.clip(reg.predict(Xs)[0], 0, 100))))
