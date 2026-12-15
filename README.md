Ecowitt-Gateway im Livebetrieb:
https://ecowitt.zewn.org

Die Dateien index.php und post.php werden in das html-Verzeichnis geladen mit chmod 755
Erstellen Sie dann den Unterordner config/ den Unterordner config/cache und den Unterordner config/status
Der Unterordner config/ muss durch Zugriff von außen mit .htaccess geschützt werden
um die Konfigurationsdateien vor fremden einblicken zu schützen. Die Passwörter
für die Registrierung eines IOT werden dort verschlüsselt abgelegt. Achten Sie darauf,
alle Dateien mit chmod 755 abzulegen. Durch Registrierung des ersten IOT werden die
Konfigurationsdateien automatisch angelegt. Das IOT selbst muss dann auf:
https://ecowitt.zewn.org/post.php zeigen. Porst 80 unt Intervall 60 Sekunden.
Ein IOT sendet dann an die post.php und diese übernimtm die Aufgabe, die Wetterdaten
entsprechend der persönlichen Konfiguration dann abzuarbeiten und weiter zu verteilen.

Ecowitt Gateway in Live Operation:
https://ecowitt.zewn.org

Upload the index.php and post.php files into the html directory with chmod 755.
Then create the config/ subdirectory, the config/cache subdirectory, and the config/status subdirectory.
The config/ subdirectory must be protected against external access using .htaccess to shield the configuration files from 
unauthorized viewing. Passwords for registering an IoT device are stored there encrypted. Make sure all files are placed with chmod 755.
When the first IoT device registers, the configuration files are created automatically. The IoT device itself must then point to:
https://ecowitt.zewn.org/post.php using port 80 and a 60-second interval.

An IoT device then sends data to post.php, which takes over the task of processing the weather
data according to the individual configuration and forwarding it further.
