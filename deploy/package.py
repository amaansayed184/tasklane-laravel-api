"""Build a clean Docker context from the three committed repositories."""
from io import BytesIO
from pathlib import Path
from subprocess import check_output
from tempfile import mkdtemp
from zipfile import ZipFile

root = Path(__file__).resolve().parents[2]
out = Path(mkdtemp(prefix="tasklane-release-"))
for repo, files in {
    "laravel-api": ["app", "artisan", "bootstrap", "composer.json", "composer.lock", "config",
                    "database/migrations", "deploy", "public", "routes", "storage"],
    "django-overdue": ["manage.py", "requirements.txt", "config", "overdue"],
    "react-frontend": ["src", "public", "index.html", "package.json", "package-lock.json",
                       "tsconfig.json", "vite.config.ts"],
}.items():
    archive = check_output(["git", "archive", "--format=zip", "HEAD", "--", *files], cwd=root / repo)
    with ZipFile(BytesIO(archive)) as z:
        if any(Path(f).name.startswith(".env") for f in z.namelist()):
            raise ValueError("Refusing to package environment files")
        z.extractall(out / repo)
(out / "Dockerfile").write_bytes((out / "laravel-api/deploy/Dockerfile").read_bytes())
print(out)
