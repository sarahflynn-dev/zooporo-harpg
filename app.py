from flask import Flask, abort, render_template

app = Flask(__name__)

# Breed URL slug -> display name. Each slug has a template at templates/breeds/<slug>.html.
BREEDS = {
    "loshenka": "Loshenka",
    "vasteuro": "Vasteuro",
    "arph": "American Royal Performance Horse",
    "fionnbarr": "Fionnbarr",
    "sharnaei": "Shar'naei",
    "lyca": "Lyca Mustang",
    "dc": "Dungeon Coursers",
}

@app.route("/")
def index():
    return render_template("index.html")

@app.route("/stables")
def horses():
    return render_template("stables.html")

@app.route("/staff")
def staff():
    return render_template("staff.html")

@app.route("/breeds/<slug>")
def breed(slug):
    if slug not in BREEDS:
        abort(404)
    return render_template(f"breeds/{slug}.html", breed_name=BREEDS[slug])

if __name__ == "__main__":
    app.run(debug=True)
