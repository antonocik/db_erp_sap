CREATE TABLE IF NOT EXISTS company_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    nama_perusahaan VARCHAR(150) NOT NULL,
    alamat VARCHAR(255) NOT NULL DEFAULT '',
    telepon VARCHAR(50) NOT NULL DEFAULT '',
    email VARCHAR(120) NOT NULL DEFAULT '',
    npwp VARCHAR(40) NOT NULL DEFAULT '',
    nama_bank VARCHAR(100) NOT NULL DEFAULT '',
    nomor_rekening VARCHAR(50) NOT NULL DEFAULT '',
    nama_pemilik_rekening VARCHAR(150) NOT NULL DEFAULT '',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB;

INSERT IGNORE INTO company_settings
    (id, nama_perusahaan, alamat, telepon, email, npwp)
VALUES
    (1, 'PT Sumber Rejeki Abadi', 'Jl. Raya Industri No. 88, Jakarta Timur 13910',
     '(021) 555-0188', 'finance@sumberrejeki.co.id', '');
