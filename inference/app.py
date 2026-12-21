"""Inference service: loads model_bundle.joblib once and serves predictions to the PHP API."""
import os
from pathlib import Path

import joblib
import pandas as pd
from fastapi import FastAPI, HTTPException
from pydantic import BaseModel

MODEL_PATH = Path(os.getenv("MODEL_PATH", Path(__file__).resolve().parent.parent / "model" / "model_bundle.joblib"))

bundle = joblib.load(MODEL_PATH)
model = bundle["model"]
FEATURES: list[str] = bundle["feature_columns"]
CLASS_NAMES: dict = {int(k): v for k, v in bundle["class_names"].items()}

ct = model.steps[0][1]
CAT_COLS: list[str] = list(ct.transformers_[0][2])
NUM_COLS: list[str] = [c for c in FEATURES if c not in CAT_COLS]
CATEGORIES = {c: [str(x) for x in cats] for c, cats in zip(CAT_COLS, ct.named_transformers_["categorical"].categories_)}
CLASSES = [int(c) for c in model.classes_]

app = FastAPI(title="IDS inference service")


class PredictRequest(BaseModel):
    records: list[dict]


@app.get("/health")
def health():
    return {"status": "ok", "model": bundle.get("selected_model"), "features": len(FEATURES)}


@app.get("/meta")
def meta():
    return {
        "model": bundle.get("selected_model"),
        "target": bundle.get("target_name"),
        "classes": CLASS_NAMES,
        "features": FEATURES,
        "categorical": CATEGORIES,
        "numeric": NUM_COLS,
    }


@app.post("/predict")
def predict(req: PredictRequest):
    if not req.records:
        raise HTTPException(400, "records must not be empty")
    df = pd.DataFrame(req.records).reindex(columns=FEATURES)
    for c in CAT_COLS:
        df[c] = df[c].fillna("-").astype(str)
    for c in NUM_COLS:
        df[c] = pd.to_numeric(df[c], errors="coerce").fillna(0)

    proba = model.predict_proba(df)
    out = []
    for row in proba:
        idx = int(row.argmax())
        label = CLASSES[idx]
        probs = {CLASS_NAMES.get(c, str(c)): round(float(p), 6) for c, p in zip(CLASSES, row)}
        out.append({
            "label": label,
            "class": CLASS_NAMES.get(label, str(label)),
            "confidence": round(float(row[idx]), 6),
            "probabilities": probs,
        })
    return {"predictions": out}
