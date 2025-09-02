<div class="panel panel-default">
    <div class="panel-heading">
        <h4>OnlyOffice Integration Setup Guide</h4>
    </div>
    <div class="panel-body">
        <h5>Docker Configuration Required</h5>
        <p>To fix the OnlyOffice integration, you need to configure your Docker setup properly:</p>
        
        <h6>1. OnlyOffice Docker Compose (with RabbitMQ):</h6>
        <pre><code>version: '3.7'
services:
  onlyoffice:
    image: onlyoffice/documentserver:latest
    container_name: onlyoffice
    ports:
      - "8081:80"
    environment:
      - JWT_ENABLED=false
      - AMQP_URI=amqp://guest:guest@rabbitmq:5672
    depends_on:
      - rabbitmq
    networks:
      - espocrm_network

  rabbitmq:
    image: rabbitmq:3.8-management
    container_name: rabbitmq
    environment:
      - RABBITMQ_DEFAULT_USER=guest
      - RABBITMQ_DEFAULT_PASS=guest
    ports:
      - "5672:5672"
      - "15672:15672"
    networks:
      - espocrm_network

networks:
  espocrm_network:
    external: true</code></pre>

        <h6>2. EspoCRM Configuration:</h6>
        <p>Add to your EspoCRM config file (data/config.php):</p>
        <pre><code>'onlyOfficeUrl' => 'http://onlyoffice:80'</code></pre>
        
        <h6>3. Network Setup:</h6>
        <ul>
            <li>Ensure all containers are on the same Docker network</li>
            <li>OnlyOffice needs RabbitMQ for document processing</li>
            <li>EspoCRM must be able to reach OnlyOffice via container name</li>
        </ul>

        <h6>4. Alternative Simple Setup (without RabbitMQ):</h6>
        <p>Use OnlyOffice Community Edition which doesn't require RabbitMQ:</p>
        <pre><code>docker run -d -p 8081:80 \
  -e JWT_ENABLED=false \
  --name onlyoffice \
  --network espocrm_network \
  onlyoffice/documentserver:6.4.2</code></pre>
    </div>
</div>