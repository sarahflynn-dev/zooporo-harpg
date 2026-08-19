from flask import Flask

app = Flask("Zooporo HARPG")

@app.route("/")
def hello():
    return "Hello World from Zooporo HARPG!"

if __name__ == "__main__":
    app.run(debug=True)