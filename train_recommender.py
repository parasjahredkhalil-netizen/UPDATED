#!/usr/bin/env python3
"""
Train and save the recommendation RandomForest model for Community Bar & Cafe.

Usage:
  python train_recommender.py path/to/cafe_dataset.csv

The dataset should include the columns:
- Time_of_Day
- Day_of_Week
- Last_Item
- Second_Last_Item
- Total_Orders
- Next_Item

The script saves:
- recommendation_model.pkl
- label_encoder.pkl
"""

import argparse
import os
import pickle

import numpy as np
import pandas as pd
from sklearn.compose import ColumnTransformer
from sklearn.ensemble import RandomForestClassifier
from sklearn.metrics import accuracy_score, classification_report
from sklearn.model_selection import GridSearchCV, train_test_split
from sklearn.pipeline import Pipeline
from sklearn.preprocessing import LabelEncoder, OneHotEncoder, StandardScaler


def build_pipeline(categorical_cols, numerical_cols):
    preprocessor = ColumnTransformer([
        ('cat', OneHotEncoder(handle_unknown='ignore', sparse_output=False), categorical_cols),
        ('num', StandardScaler(), numerical_cols)
    ])
    model = RandomForestClassifier(class_weight='balanced', random_state=42)
    pipeline = Pipeline([
        ('preprocess', preprocessor),
        ('model', model)
    ])
    return pipeline


def load_dataset(csv_path):
    df = pd.read_csv(csv_path)
    if 'User_ID' in df.columns:
        df = df.drop(columns=['User_ID'])

    if 'Next_Item' not in df.columns:
        raise ValueError('Dataset must include the Next_Item column.')

    df['Item_Sequence'] = df['Second_Last_Item'].astype(str) + '_' + df['Last_Item'].astype(str)
    return df


def train_and_save(csv_path, model_output, encoder_output):
    df = load_dataset(csv_path)

    required = ['Time_of_Day', 'Day_of_Week', 'Last_Item', 'Second_Last_Item', 'Total_Orders']
    missing = [col for col in required if col not in df.columns]
    if missing:
        raise ValueError(f'Missing required columns: {missing}')

    X = df[required + ['Item_Sequence']]
    y = df['Next_Item']

    label_encoder = LabelEncoder()
    y_encoded = label_encoder.fit_transform(y)

    categorical_cols = ['Time_of_Day', 'Day_of_Week', 'Last_Item', 'Second_Last_Item', 'Item_Sequence']
    numerical_cols = ['Total_Orders']

    pipeline = build_pipeline(categorical_cols, numerical_cols)

    X_train, X_test, y_train, y_test = train_test_split(X, y_encoded, test_size=0.25, random_state=42)

    param_grid = {
        'model__n_estimators': [100, 200],
        'model__max_depth': [10, 20, None],
        'model__min_samples_split': [2, 5]
    }

    grid = GridSearchCV(pipeline, param_grid, cv=5, n_jobs=-1, verbose=1)
    grid.fit(X_train, y_train)

    print('Best parameters:', grid.best_params_)

    best_model = grid.best_estimator_
    y_pred = best_model.predict(X_test)
    accuracy = accuracy_score(y_test, y_pred)
    print(f'Validation accuracy: {accuracy:.4f}')
    print('\nClassification report:')
    print(classification_report(y_test, y_pred, zero_division=0))

    with open(model_output, 'wb') as f:
        pickle.dump(best_model, f)
    with open(encoder_output, 'wb') as f:
        pickle.dump(label_encoder, f)

    print(f'✅ Saved model to {model_output}')
    print(f'✅ Saved label encoder to {encoder_output}')


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description='Train the random forest recommender model')
    parser.add_argument('csv_path', help='Path to the training dataset CSV')
    parser.add_argument('--model', default=os.path.join('models','recommendation_model.pkl'), help='Output model path')
    parser.add_argument('--encoder', default=os.path.join('models','label_encoder.pkl'), help='Output label encoder path')
    args = parser.parse_args()

    if not os.path.exists(args.csv_path):
        raise FileNotFoundError(f'Cannot find dataset: {args.csv_path}')

    train_and_save(args.csv_path, args.model, args.encoder)
