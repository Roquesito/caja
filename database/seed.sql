-- Tarifario TUPA Oficial: IESP "JOAQUÍN REÁTEGUI MEDINA" (Nauta, Loreto)
-- Fuente: tupa.pdf (8 categorías con partida/código de pago y 88 conceptos)

INSERT INTO settings (`key`, `value`) VALUES
('business_name', 'IESP "JOAQUÍN REÁTEGUI MEDINA"'),
('business_tax_id', '20123456789'),
('business_address', 'Nauta - Loreto, Perú'),
('business_phone', 'Oficina de Tesorería / Caja'),
('ticket_footer', 'Conserve este Recibo de Caja para presentar en Secretaría Académica o Mesa de Partes.'),
('academic_period', '2026-II'),
('currency_code', 'PEN'),
('currency_symbol', 'S/'),
('tax_name', 'IGV'),
('tax_rate', '0')
ON DUPLICATE KEY UPDATE `value` = VALUES(`value`);

INSERT INTO cash_registers (id, code, name, branch_name, ticket_series, last_ticket_number, active) VALUES
(1, 'TES-01', 'Ventanilla 1 - Tesorería', 'IESP Joaquín Reátegui Medina', 'RC01', 0, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), branch_name = VALUES(branch_name), ticket_series = VALUES(ticket_series);

INSERT INTO bank_accounts (
    id, bank_name, account_type, account_number, cci, holder_name,
    currency_code, qr_mode, base_emv_payload, qr_timeout_seconds, require_operation_number, active
) VALUES (
    1,
    'BBVA',
    'Cuenta Corriente RDR Soles',
    '0011-0123-0100045678',
    '011-123-000100045678-90',
    'IESP JOAQUIN REATEGUI MEDINA',
    'PEN',
    'emvco_dynamic',
    '00020101021126380014pe.com.bbva.qr011600110123010004565204829953036045802PE5924IESP JOAQUIN REATEGUI M.6005NAUTA6304A1B2',
    300,
    1,
    1
) ON DUPLICATE KEY UPDATE account_type = VALUES(account_type), holder_name = VALUES(holder_name);

INSERT INTO categories (id, name, description) VALUES
(1, 'Carnets (Cód. 996)', 'Partida 1.2.3.001 - Carnets de estudiante, docente y administrativo'),
(2, 'Inscripción Postulante (Cód. 991)', 'Partida 1.2.3.002 - Inscripción de postulantes regulares'),
(3, 'Títulos, Const. y Certif. (Cód. 992)', 'Partida 1.2.3.003 - Títulos, constancias y certificados'),
(4, 'Matrícula y Ratificación (Cód. 993)', 'Partida 1.2.3.009 - Matrículas, licencias y reservas'),
(5, 'Convalidación (Cód. 994)', 'Partida 1.2.3.010 - Convalidación por asignatura y prácticas'),
(6, 'Traslados (Cód. 995)', 'Partida 1.2.3.011 - Traslados internos y externos'),
(7, 'Educacionales (Cód. 996)', 'Partida 1.2.3.015 - Trámites académicos, titulación y formación continua'),
(8, 'Ingr. Prod. y Alq. Inmueb. (Cód. 997)', 'Partida 1.2.3.099 - Producción agropecuaria, impresiones/ploteo y alquileres')
ON DUPLICATE KEY UPDATE name = VALUES(name), description = VALUES(description);

INSERT INTO products (category_id, sku, name, unit, sale_price, tax_rate, is_service, stock, min_stock) VALUES
-- 1.2.3.001 CARNETS (Cód. 996)
(1, '996-01', 'Carnet de Estudiante', 'UND', 10.00, 0.00, 1, 0, 0),
(1, '996-02', 'Carnet de Docente / Administrativo', 'UND', 10.00, 0.00, 1, 0, 0),

-- 1.2.3.002 INSCRIPCION DE POSTULANTE (Cód. 991)
(2, '991-01', 'Inscripción de postulantes regulares', 'TRAM', 200.00, 0.00, 1, 0, 0),

-- 1.2.3.003 TITULOS, CONST. Y CERTIF. (Cód. 992)
(3, '992-01', 'Formato de Título Profesional', 'TRAM', 150.00, 0.00, 1, 0, 0),
(3, '992-02', 'Constancia de no adeudar', 'TRAM', 10.00, 0.00, 1, 0, 0),
(3, '992-03', 'Constancia de estudio', 'TRAM', 20.00, 0.00, 1, 0, 0),
(3, '992-04', 'Constancia de Prácticas I - II - III c/u', 'TRAM', 11.00, 0.00, 1, 0, 0),
(3, '992-05', 'Constancia de Récord de Notas', 'TRAM', 11.00, 0.00, 1, 0, 0),
(3, '992-06', 'Certificado de Estudios', 'TRAM', 100.00, 0.00, 1, 0, 0),
(3, '992-07', 'Constancia de Egresado', 'TRAM', 80.00, 0.00, 1, 0, 0),
(3, '992-08', 'Certificado Modular I - II - III c/u', 'TRAM', 71.00, 0.00, 1, 0, 0),
(3, '992-09', 'Otros Certificados o Constancias', 'TRAM', 20.00, 0.00, 1, 0, 0),
(3, '992-10', 'Duplicado de Certificado Modular', 'TRAM', 71.00, 0.00, 1, 0, 0),

-- 1.2.3.009 MATRIC. Y RATIF. DE MATRIC. (Cód. 993)
(4, '993-01', 'Matrícula de alumnos regulares', 'TRAM', 120.00, 0.00, 1, 0, 0),
(4, '993-02', 'Matrícula extemporánea de alumnos regulares', 'TRAM', 150.00, 0.00, 1, 0, 0),
(4, '993-03', 'Matrícula de profesionales', 'TRAM', 150.00, 0.00, 1, 0, 0),
(4, '993-04', 'Matrícula de repitencia', 'TRAM', 120.00, 0.00, 1, 0, 0),
(4, '993-05', 'Licencia', 'TRAM', 120.00, 0.00, 1, 0, 0),
(4, '993-06', 'Reserva de matrícula', 'TRAM', 120.00, 0.00, 1, 0, 0),

-- 1.2.3.010 CONVALIDACION POR ASIG. (Cód. 994)
(5, '994-01', 'Convalidación por asignatura', 'TRAM', 25.00, 0.00, 1, 0, 0),
(5, '994-02', 'Convalidación de Práctica por Trabajo por Módulos I, II, III, IV, V', 'TRAM', 100.00, 0.00, 1, 0, 0),

-- 1.2.3.011 TRASLADOS (Cód. 995)
(6, '995-01', 'Traslado Externo privado', 'TRAM', 250.00, 0.00, 1, 0, 0),
(6, '995-02', 'Traslado Externo público', 'TRAM', 150.00, 0.00, 1, 0, 0),
(6, '995-03', 'Traslado Interno', 'TRAM', 100.00, 0.00, 1, 0, 0),

-- 1.2.3.015 EDUCACIONALES (Cód. 996)
(7, '996-03', 'FUT', 'UND', 1.00, 0.00, 1, 0, 0),
(7, '996-04', 'Repitencia por unidad didáctica', 'TRAM', 30.00, 0.00, 1, 0, 0),
(7, '996-05', 'Formato de Prácticas I - II - III c/u', 'UND', 11.00, 0.00, 1, 0, 0),
(7, '996-06', 'Examen Extraordinario', 'TRAM', 270.00, 0.00, 1, 0, 0),
(7, '996-07', 'Cambio de aula', 'TRAM', 50.00, 0.00, 1, 0, 0),
(7, '996-08', 'Reingreso a la institución', 'TRAM', 120.00, 0.00, 1, 0, 0),
(7, '996-09', 'Incorporación al trabajo monográfico', 'TRAM', 100.00, 0.00, 1, 0, 0),
(7, '996-10', 'Revisión de práctica Final lineal', 'TRAM', 11.00, 0.00, 1, 0, 0),
(7, '996-11', 'Revisión de Informe de Trabajo Monográfico (Proyecto tesis)', 'TRAM', 60.00, 0.00, 1, 0, 0),
(7, '996-12', 'Revisión de Perfil Proyecto de Tesis', 'TRAM', 40.00, 0.00, 1, 0, 0),
(7, '996-13', 'Revisión Informe práctica Modular 1, 2, 3, 4, 5', 'TRAM', 11.00, 0.00, 1, 0, 0),
(7, '996-14', 'Derecho de titulación', 'TRAM', 150.00, 0.00, 1, 0, 0),
(7, '996-15', 'Derecho de trámite de titulación', 'TRAM', 10.00, 0.00, 1, 0, 0),
(7, '996-16', 'Examen de Suficiencia Profesional', 'TRAM', 150.00, 0.00, 1, 0, 0),
(7, '996-17', 'Trabajo de Aplicación Profesional', 'TRAM', 150.00, 0.00, 1, 0, 0),
(7, '996-18', 'Examen de Idioma Extranjero y/o Lengua Originaria', 'TRAM', 41.00, 0.00, 1, 0, 0),
(7, '996-19', 'Syllabus (Sílabos)', 'TRAM', 10.00, 0.00, 1, 0, 0),
(7, '996-20', 'Retiro de Documentos', 'TRAM', 11.00, 0.00, 1, 0, 0),
(7, '996-21', 'Revisión curricular', 'TRAM', 11.00, 0.00, 1, 0, 0),
(7, '996-22', 'Grado de bachiller técnico', 'TRAM', 250.00, 0.00, 1, 0, 0),
(7, '996-23', 'Caligrafiado de título profesional', 'TRAM', 50.00, 0.00, 1, 0, 0),
(7, '996-24', 'Reglamento de Título/Prácticas', 'UND', 11.00, 0.00, 1, 0, 0),
(7, '996-25', 'Copia certificada de hoja por trámite', 'HOJA', 0.50, 0.00, 1, 0, 0),
(7, '996-26', 'Duplicado de Título/Formato/Caligrafiado', 'TRAM', 200.00, 0.00, 1, 0, 0),
(7, '996-27', 'Rectificación de nombres y apellidos de título', 'TRAM', 480.00, 0.00, 1, 0, 0),
(7, '996-28', 'Duplicado de título', 'TRAM', 480.00, 0.00, 1, 0, 0),
(7, '996-29', 'Copia autenticada de título profesional/certificado de estudio', 'TRAM', 10.00, 0.00, 1, 0, 0),
(7, '996-30', 'Duplicado de tarjeta de Información x semestre', 'TRAM', 5.00, 0.00, 1, 0, 0),
(7, '996-31', 'Duplicado de ficha de matrícula', 'TRAM', 10.00, 0.00, 1, 0, 0),
(7, '996-32', 'Certificado de Formación Continua Cursos', 'TRAM', 40.00, 0.00, 1, 0, 0),
(7, '996-33', 'Certificado de Formación Continua Actualizaciones', 'TRAM', 60.00, 0.00, 1, 0, 0),
(7, '996-34', 'Otros ingresos educacionales', 'TRAM', 0.00, 0.00, 1, 0, 0),

-- 1.2.3.099 INGRES. PROD. Y ALQ. INMUEB. (Cód. 997)
(8, '997-01', 'Cerdos lechones, Gorrino x kg', 'KG', 20.00, 0.00, 1, 0, 0),
(8, '997-02', 'Cerdos Adultos x kg', 'KG', 10.00, 0.00, 1, 0, 0),
(8, '997-03', 'Vacunos x kg', 'KG', 12.00, 0.00, 1, 0, 0),
(8, '997-04', 'Aves de carne x kg', 'KG', 10.00, 0.00, 1, 0, 0),
(8, '997-05', 'Conejo recría', 'UND', 20.00, 0.00, 1, 0, 0),
(8, '997-06', 'Conejos adultos', 'UND', 60.00, 0.00, 1, 0, 0),
(8, '997-07', 'Cuyes adulto', 'UND', 30.00, 0.00, 1, 0, 0),
(8, '997-08', 'Cuyes recría', 'UND', 15.00, 0.00, 1, 0, 0),
(8, '997-09', 'Lombriz x millar', 'MILL', 100.00, 0.00, 1, 0, 0),
(8, '997-10', 'Humus de lombriz x kg', 'KG', 1.00, 0.00, 1, 0, 0),
(8, '997-11', 'Servicios copias fotostáticas por cara', 'CARA', 0.10, 0.00, 1, 0, 0),
(8, '997-12', 'Servicio de Internet por hora', 'HORA', 1.50, 0.00, 1, 0, 0),
(8, '997-13', 'Servicio de ploteo impresiones en lámina A0 B/N x hoja', 'HOJA', 12.00, 0.00, 1, 0, 0),
(8, '997-14', 'Servicio de ploteo impresiones en lámina A0 Color x hoja', 'HOJA', 25.00, 0.00, 1, 0, 0),
(8, '997-15', 'Servicio de ploteo impresiones en lámina A1 B/N x hoja', 'HOJA', 8.00, 0.00, 1, 0, 0),
(8, '997-16', 'Servicio de ploteo impresiones en lámina A1 Color x hoja', 'HOJA', 15.00, 0.00, 1, 0, 0),
(8, '997-17', 'Servicio de ploteo impresiones en lámina A2 B/N x hoja', 'HOJA', 4.00, 0.00, 1, 0, 0),
(8, '997-18', 'Servicio de ploteo impresiones en lámina A2 Color x hoja', 'HOJA', 8.00, 0.00, 1, 0, 0),
(8, '997-19', 'Servicio de ploteo impresiones en lámina A3 B/N x hoja', 'HOJA', 2.50, 0.00, 1, 0, 0),
(8, '997-20', 'Servicio de ploteo impresiones en lámina A3 Color x hoja', 'HOJA', 5.00, 0.00, 1, 0, 0),
(8, '997-21', 'Otros Ingresos de producción', 'UND', 0.00, 0.00, 1, 0, 0),
(8, '997-22', 'Alquiler de proyector por hora', 'HORA', 40.00, 0.00, 1, 0, 0),
(8, '997-23', 'Alquiler de Auditorium', 'EVTO', 80.00, 0.00, 1, 0, 0),
(8, '997-24', 'Alquiler Equipo de Sonido por evento', 'EVTO', 50.00, 0.00, 1, 0, 0),
(8, '997-25', 'Alquiler de Sala de Cómputo por máquina la hora', 'HORA', 2.00, 0.00, 1, 0, 0),
(8, '997-26', 'Alquiler de aulas x día', 'DIA', 50.00, 0.00, 1, 0, 0),
(8, '997-27', 'Alquiler de kiosco x mes (cafetín)', 'MES', 300.00, 0.00, 1, 0, 0),
(8, '997-28', 'Alquiler de Bus', 'SERV', 560.00, 0.00, 1, 0, 0),
(8, '997-29', 'Alquiler de Minivan', 'SERV', 320.00, 0.00, 1, 0, 0),
(8, '997-30', 'Alquiler de cancha sintética x hora', 'HORA', 60.00, 0.00, 1, 0, 0),
(8, '997-31', 'Alquiler de cancha sintética x partido mañana', 'PART', 12.00, 0.00, 1, 0, 0),
(8, '997-32', 'Alquiler de cancha sintética x partido noche', 'PART', 24.00, 0.00, 1, 0, 0),
(8, '997-33', 'Otros Ingresos', 'UND', 0.00, 0.00, 1, 0, 0)
ON DUPLICATE KEY UPDATE name = VALUES(name), sale_price = VALUES(sale_price), category_id = VALUES(category_id), unit = VALUES(unit);

INSERT INTO study_programs (code, name, semesters, active) VALUES
('AGR', 'Producción Agropecuaria', 6, 1),
('ENF', 'Enfermería Técnica', 6, 1),
('CON', 'Contabilidad', 6, 1),
('DSI', 'Desarrollo de Sistemas de Información', 6, 1),
('ADM', 'Administración de Empresas', 6, 1),
('MEC', 'Mecatrónica Automotriz', 6, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name), semesters = VALUES(semesters);

INSERT INTO customers (document_type, document_number, name, student_code, program_name, semester, shift, phone, email, credit_limit, credit_balance) VALUES
('DNI', '72345611', 'Quispe Ramos, Lucía Fernanda', '2026-DSI-001', 'Desarrollo de Sistemas de Información', 'IV Ciclo', 'Mañana', '987654321', 'lucia.quispe@iestp.edu.pe', 500.00, 0.00),
('DNI', '73456722', 'Mendoza Flores, Diego Alonso', '2026-ENF-014', 'Enfermería Técnica', 'II Ciclo', 'Tarde', '912345678', 'diego.mendoza@iestp.edu.pe', 500.00, 0.00),
('DNI', '74567833', 'Salazar Torres, Valeria Sofía', '2025-CON-008', 'Contabilidad', 'VI Ciclo', 'Noche', '955443322', 'valeria.salazar@iestp.edu.pe', 500.00, 90.00),
('DNI', '75678944', 'Huamán Castro, Kevin Jesús', '2026-AGR-021', 'Producción Agropecuaria', 'I Ciclo', 'Mañana', '966778899', 'kevin.huaman@iestp.edu.pe', 300.00, 0.00)
ON DUPLICATE KEY UPDATE name = VALUES(name), student_code = VALUES(student_code), program_name = VALUES(program_name), semester = VALUES(semester), shift = VALUES(shift);
