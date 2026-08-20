from flask import Flask, render_template

app = Flask(__name__)

@app.route("/")
def index():
    return render_template("index.html")

@app.route("/stables")
def horses():
    return render_template("stables.html")

@app.route("/staff")
def staff():
    return render_template("staff.html")

@app.route("/breeds/loshenka")
def loshenka():
    return render_template("breeds/loshenka.html")

@app.route("/breeds/vasteuro")
def vasteuro():
    return render_template("breeds/vasteuro.html")  

@app.route("/breed/arph")
def arph():
    return render_template("breeds/arph.html")

@app.route("/breed/fionnbarr")
def fionnbarr():
    return render_template("breeds/fionnbarr.html")

@app.route("/breed/lyca")
def lyca():
    return render_template("breeds/lyca.html")  

@app.route("/breed/dc")
def dc():
    return render_template("breeds/dc.html")

@app.route("/breed/sharnaei")
def sharnaei():
    return render_template("breeds/sharnaei.html")

if __name__ == "__main__":
    app.run(debug=True)
