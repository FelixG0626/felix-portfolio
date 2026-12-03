# Felix Gan · Portfolio

A public portfolio rendered by Flask. The gallery and contact details are in
`templates/index.html`. There is no database, sign-in, or upload dashboard.

## Local preview

```sh
python3 -m venv .venv
source .venv/bin/activate
pip install -r requirements.txt
flask --app app run
```

Open http://127.0.0.1:5000. The résumé button opens a preview with Cancel
and Download PDF actions. The public PDF and its preview are in `static/resume/`.

## ProFreeHost deployment

[The live portfolio](https://felix-g.unaux.com/) uses a static export of the Flask
home page. Render `/` with Flask, upload the files in `static/` to a versioned
directory under `htdocs`, and update the rendered asset URLs to point there.
Upload the rendered HTML as `htdocs/index.php` so the existing document-root
entry serves the export. The exported page contains HTML only and has no
database or application backend.

### Automatic deployment

The GitHub Actions workflow deploys when a commit is pushed or merged into
`main`. In the GitHub repository, open **Settings → Secrets and variables →
Actions** and add `PROFREEHOST_FTP_USERNAME` and `PROFREEHOST_FTP_PASSWORD`
using the FTP credentials in the ProFreeHost control panel. The workflow builds
the static page, uploads assets using verified FTPS, checks the résumé PDF and
staged page, then moves the staged page into place.
