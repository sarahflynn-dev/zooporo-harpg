#!/bin/sh
# One-time setup on the DreamHost server for deploying with `git push dreamhost php-site`.
# Creates the bare repository ~/repos/harpg.git with a post-receive hook that checks the pushed
# php-site branch out into the site folder and runs bin/init-db.php. Safe to run again.
#
# Run it from your computer (Windows PowerShell):
#   cmd /c "ssh sayjaydev@pdx1-shared-a3-10.dreamhost.com sh -s < bin\dreamhost-git-setup.sh"
# or from macOS/Linux:
#   ssh USER@HOST sh -s < bin/dreamhost-git-setup.sh
set -e

REPO="$HOME/repos/harpg.git"
TARGET="$HOME/harpg.zooporo.com"

if [ ! -d "$REPO" ]; then
    mkdir -p "$REPO"
    git init --bare --quiet "$REPO"
    echo "Created $REPO"
else
    echo "$REPO already exists"
fi

cat > "$REPO/hooks/post-receive" <<HOOK
#!/bin/sh
TARGET="$TARGET"
BRANCH="php-site"
while read old new ref; do
  if [ "\$ref" = "refs/heads/\$BRANCH" ]; then
    mkdir -p "\$TARGET"
    git --work-tree="\$TARGET" --git-dir="$REPO" checkout -f "\$BRANCH"
    echo "Deployed \$BRANCH to \$TARGET"
    cd "\$TARGET" && /usr/local/php84/bin/php bin/init-db.php
  fi
done
HOOK
chmod +x "$REPO/hooks/post-receive"
echo "Installed the deploy hook (site folder: $TARGET)"
echo "Now push from your computer: git push dreamhost php-site"
