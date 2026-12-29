
CREATE TABLE IF NOT EXISTS Uporabnik (
    id SERIAL PRIMARY KEY,
    ime VARCHAR(50) NOT NULL,
    priimek VARCHAR(50) NOT NULL,
    eposta VARCHAR(100) NOT NULL UNIQUE,
    geslo_hash VARCHAR(255) NOT NULL,
    ustvarjen_ob TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS Skupina (
    id SERIAL PRIMARY KEY,
    naziv VARCHAR(100) NOT NULL,
    opis TEXT,
    ustvaril_uporabnik_id INT NOT NULL,
    ustvarjeno_ob TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (ustvaril_uporabnik_id) REFERENCES Uporabnik(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS Clanstvo (
    id SERIAL PRIMARY KEY,
    uporabnik_id INT NOT NULL,
    skupina_id INT NOT NULL,
    datum_pridruzitve TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (uporabnik_id) REFERENCES Uporabnik(id) ON DELETE CASCADE,
    FOREIGN KEY (skupina_id) REFERENCES Skupina(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS Kategorija (
    id SERIAL PRIMARY KEY,
    naziv VARCHAR(50) NOT NULL
);

CREATE TABLE IF NOT EXISTS Strosek (
    id SERIAL PRIMARY KEY,
    skupina_id INT NOT NULL,
    placnik_id INT NOT NULL,
    kategorija_id INT NOT NULL,
    naziv VARCHAR(100) NOT NULL,
    znesek NUMERIC(10,2) NOT NULL,
    datum DATE NOT NULL,
    FOREIGN KEY (skupina_id) REFERENCES Skupina(id) ON DELETE CASCADE,
    FOREIGN KEY (placnik_id) REFERENCES Uporabnik(id) ON DELETE CASCADE,
    FOREIGN KEY (kategorija_id) REFERENCES Kategorija(id) ON DELETE CASCADE
);

-- Testni podatki

INSERT INTO Uporabnik (ime, priimek, eposta, geslo_hash) VALUES
('Janez', 'Novak', 'janez@example.com', '$2y$10$eImiTXuWVxfM37uY4JANjOL.81F89j0.d9XmO5e8RzXqO1e1f1G1G'),
('Maja', 'Kovač', 'maja@example.com', '$2y$10$eImiTXuWVxfM37uY4JANjOL.81F89j0.d9XmO5e8RzXqO1e1f1G1G'),
('Luka', 'Horvat', 'luka@example.com', '$2y$10$eImiTXuWVxfM37uY4JANjOL.81F89j0.d9XmO5e8RzXqO1e1f1G1G');

INSERT INTO Skupina (naziv, opis, ustvaril_uporabnik_id) VALUES
('Stanovanje Maribor', 'Skupni stroški za najemnino in stanovanje', 1),
('Izlet v Rim', 'Stroški potovanja in hrane v Rimu', 2);

INSERT INTO Clanstvo (uporabnik_id, skupina_id) VALUES
(1, 1),
(2, 1),
(3, 1),
(1, 2),
(2, 2);

INSERT INTO Kategorija (naziv) VALUES
('Hrana in trgovina'),
('Najemnina in računi'),
('Zabava in potovanja'),
('Ostalo');

INSERT INTO Strosek (skupina_id, placnik_id, kategorija_id, naziv, znesek, datum) VALUES
(1, 1, 1, 'Trgovina Hofer', 45.50, '2026-10-01'),
(1, 2, 2, 'Elektrika za september', 62.00, '2026-10-05'),
(1, 3, 1, 'Trgovina Spar', 28.30, '2026-10-10'),
(2, 1, 3, 'Letalske karte', 150.00, '2026-10-12');